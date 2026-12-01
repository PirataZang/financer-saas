<?php

namespace App\Service;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    private const TOKEN_TTL_DAYS = 7;

    private const LOGIN_MAX_FAILURES = 10;

    private const LOGIN_LOCK_SECONDS = 900;

    /** bcrypt of a random string nobody knows, compared against when the e-mail doesn't exist. */
    private const DUMMY_HASH = '$2y$12$Q3k0V0x8m4cW1n7Yb5hJXeTt0tq2bVq7F3yqk1C8Q6l1y0pZr2W5K';

    /**
     * Authenticate user and issue a new access token.
     *
     * @return array{token: string, expire_at: string, user: array}
     */
    public function login(string $email, string $password): array
    {
        // Per account, on top of the per-IP `throttle:authentication`: guesses spread over many IPs
        // still stop after LOGIN_MAX_FAILURES. ponytail: also locks the real owner out for that window.
        $throttleKey = 'login:'.mb_strtolower($email);
        if (RateLimiter::tooManyAttempts($throttleKey, self::LOGIN_MAX_FAILURES)) {
            throw ValidationException::withMessages([
                'email' => ['Muitas tentativas para esta conta. Tente de novo em '.ceil(RateLimiter::availableIn($throttleKey) / 60).' min.'],
            ]);
        }

        // Before login there is no current company: look the user up across all of them.
        $user = User::withoutGlobalScope('company')->where('email', $email)->first();

        // Unknown e-mail still pays for a bcrypt check: response time doesn't reveal which e-mails exist.
        $passwordOk = Hash::check($password, $user?->password ?? self::DUMMY_HASH);

        if (!$user || !$passwordOk || !$user->active) {
            RateLimiter::hit($throttleKey, self::LOGIN_LOCK_SECONDS);
            throw ValidationException::withMessages([
                'email' => ['Credenciais inválidas.'],
            ]);
        }

        RateLimiter::clear($throttleKey);

        // Only after the password matched, so it reveals nothing to someone guessing.
        if (!$user->master && !$user->company->isActive()) {
            throw ValidationException::withMessages([
                'email' => ['O acesso da sua empresa está suspenso ou expirado. Fale com o suporte.'],
            ]);
        }

        $token = Str::random(64);
        $expireAt = now()->addDays(self::TOKEN_TTL_DAYS);

        // Only the hash is stored: a leaked users table doesn't hand out live sessions.
        $user->forceFill([
            'token' => hash('sha256', $token),
            'expire_at' => $expireAt,
        ])->save();

        return [
            'token' => $token,
            'expire_at' => $expireAt->toIso8601String(),
            'user' => $this->sessionUser($user),
        ];
    }

    /**
     * User payload for the SPA session, including the permission keys the frontend
     * uses for menus, route guards and v-can (the API still checks every request).
     */
    public function sessionUser(User $user): array
    {
        $company = Company::find(Company::current() ?? $user->company_id);

        return [
            ...$user->toArray(),
            'master' => $user->master,
            'permissions' => $user->permissionKeys(),
            'company' => [...$company->only(['id', 'name', 'trade_name', 'active']), 'settings' => SettingsService::for($company)],
            'preferences' => SettingsService::preferences($user),
            // Masters switch between every company (company switcher), active or not.
            'companies' => $user->master
                ? Company::orderBy('name')->get()->map->only(['id', 'name', 'trade_name', 'active'])
                : [],
        ];
    }

    /**
     * Resolve an authenticated user from the given token.
     */
    public function resolveUserFromToken(string $token): ?User
    {
        $user = User::withoutGlobalScope('company')->where('token', hash('sha256', $token))->first();

        if (!$user || !$user->active || !$user->expire_at || $user->expire_at->isPast()) {
            return null;
        }

        return $user;
    }

    /**
     * Invalidate the user's access token.
     */
    public function logout(User $user): void
    {
        $user->forceFill([
            'token' => null,
            'expire_at' => null,
        ])->save();
    }
}
