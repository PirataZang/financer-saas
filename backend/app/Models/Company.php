<?php

namespace App\Models;

use App\Attributes\ProtectedColumns;
use App\Models\Concerns\Auditable;
use Closure;
use App\Service\FileService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The tenant. Not company-scoped itself; only masters manage it (routes under `master`).
 * The current tenant lives in the container ("tenant") and is set per request by
 * ResolveCompany, per run by console commands, and by Company::use() in tests.
 */
#[Fillable([
    'name', 'trade_name', 'document', 'description',
    'zip_code', 'street', 'number', 'neighborhood', 'city', 'state', 'country', 'expires_at',
])]
#[ProtectedColumns(['token', 'telegram_code', 'mail_settings', 'logo_file_id'])]
#[Hidden(['logo'])]
class Company extends Model
{
    use Auditable, SoftDeletes;

    public const DEFAULT_ID = 1;

    protected $appends = ['active', 'logo_url'];

    protected function casts(): array
    {
        return ['expires_at' => 'date:Y-m-d', 'settings' => 'array', 'mail_settings' => 'encrypted:array'];
    }

    protected static function booted(): void
    {
        static::deleting(function (Company $company) {
            if ($company->isDefault()) {
                throw new AccessDeniedHttpException('A empresa padrão não pode ser excluída.');
            }
        });
    }

    /** The logo (SettingsController::uploadLogo). Unscoped: it is shown outside the company too (switcher, portal). */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'logo_file_id')->withoutGlobalScopes();
    }

    /** "/files/{uuid}?{signed query}", relative to the API URL; null without a logo. */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn () => app(FileService::class)->url($this->logo));
    }

    /** Id of the company every query is scoped to, or null (scoped queries then return nothing). */
    public static function current(): ?int
    {
        return app()->bound('tenant') ? app('tenant') : null;
    }

    public static function use(?int $id): void
    {
        $id === null ? app()->forgetInstance('tenant') : app()->instance('tenant', $id);
    }

    /** Runs $callback scoped to company $id, then restores the previous one (a long-lived worker never leaks a tenant). */
    public static function as(int $id, Closure $callback): mixed
    {
        $previous = self::current();
        self::use($id);

        try {
            return $callback();
        } finally {
            self::use($previous);
        }
    }

    public function isDefault(): bool
    {
        return $this->id === self::DEFAULT_ID;
    }

    /** License check: a token, and today is on or before expires_at (none = no expiry). */
    public function isActive(): bool
    {
        return !$this->trashed() && $this->token && (!$this->expires_at || !$this->expires_at->endOfDay()->isPast());
    }

    protected function active(): Attribute
    {
        return Attribute::get(fn () => $this->isActive());
    }

    /** Public address of the company's Portal do cliente (/portal/<slug>), created the first time it's asked for. */
    public function portalSlug(): string
    {
        if (!$this->portal_slug) {
            $this->forceFill(['portal_slug' => Str::limit(Str::slug($this->trade_name ?: $this->name), 60, '')."-{$this->id}"])->save();
        }

        return $this->portal_slug;
    }

    public function regenerateToken(): void
    {
        $this->forceFill(['token' => Str::random(40)])->save();
    }

    public function revokeToken(): void
    {
        $this->forceFill(['token' => null])->save();
    }

    protected function document(): Attribute
    {
        return Attribute::set(fn (?string $value) => preg_replace('/\D/', '', (string) $value) ?: null);
    }

    protected function zipCode(): Attribute
    {
        return Attribute::set(fn (?string $value) => preg_replace('/\D/', '', (string) $value) ?: null);
    }

    protected function state(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value ? mb_strtoupper(trim($value)) : null);
    }
}
