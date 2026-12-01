<?php

namespace App\Service;

use App\Models\Company;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Uploaded files, per company. Two walls between tenants:
 *  - the StoredFile row (company-scoped like every model): a file is only reached through it;
 *  - the object key, built here and never taken from the request: companies/{company_id}/{folder}/{uuid}.{ext}.
 * The bucket is private and never exposed: browsers get the bytes from GET /api/files/{uuid} through a link
 * signed for one company and a few hours (an <img> can't send the bearer token).
 *
 * In HTML (documents) a file is stored as src="/api/files/{uuid}" (canonicalize). On the way out it gets a
 * signed link (links) or, for dompdf, which fetches nothing remote, its bytes as a data: URI (inline).
 */
class FileService
{
    /** Raster images only: `mimes` checks the real content, not the name; no SVG (it can carry scripts). */
    public const IMAGE_RULES = ['required', 'file', 'max:5120', 'mimes:png,jpg,jpeg,gif,webp'];

    /** Links last 2 to 3 hours: the expiry is rounded to the hour, so the same file keeps the same URL for an hour. */
    /** Photos and logos: the screen (MediaCropModal) already sends a 256 px square; the limit is for anyone else. */
    public const SQUARE_IMAGE_RULES = ['required', 'file', 'max:2048', 'mimes:png,jpg,jpeg,webp'];

    private const LINK_TTL_HOURS = 2;

    private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.files'));
    }

    public function store(UploadedFile $upload, string $folder, ?User $user): StoredFile
    {
        $uuid = (string) Str::uuid();
        $companyId = Company::current() ?? throw new \LogicException('Upload sem empresa atual.');
        $path = "companies/{$companyId}/{$folder}/{$uuid}.{$upload->guessExtension()}";

        self::disk()->put($path, $upload->getContent());

        $file = new StoredFile;
        $file->forceFill([
            'uuid' => $uuid,
            'user_id' => $user?->id,
            'path' => $path,
            'mime' => $upload->getMimeType(),
            'size' => $upload->getSize(),
            'original_name' => mb_substr($upload->getClientOriginalName(), 0, 255),
        ])->save();

        return $file;
    }

    /**
     * Query string (company, expires, signature) of a link to $file that works without a session. Same link
     * within the hour: the browser caches the image (files.show allows it) instead of fetching it again
     * every time a screen or /auth/me reloads it.
     */
    public function signedQuery(StoredFile $file): string
    {
        $url = URL::temporarySignedRoute('files.show', now()->startOfHour()->addHours(self::LINK_TTL_HOURS + 1), [
            'uuid' => $file->uuid,
            'company' => $file->company_id,
        ], absolute: false);

        return (string) parse_url($url, PHP_URL_QUERY);
    }

    /**
     * uuid => signed query for the files an HTML references. Current company only: a uuid of another
     * company pasted into a document gets no link, so it never loads.
     *
     * @return array<string, string>
     */
    public function links(string $html): array
    {
        $uuids = $this->referenced($html);

        return $uuids
            ? StoredFile::whereIn('uuid', $uuids)->get()->mapWithKeys(fn (StoredFile $f) => [$f->uuid => $this->signedQuery($f)])->all()
            : [];
    }

    /**
     * Whatever link the editor sends back (signed, with the deployment's API prefix) → src="/api/files/{uuid}".
     * HTMLPurifier fills a missing alt with the src's file name, signed query included: that goes too.
     */
    public function canonicalize(string $html): string
    {
        $html = preg_replace('#src="[^"]*/files/('.self::UUID.')(\?[^"]*)?"#i', 'src="/api/files/$1"', $html);

        return (string) preg_replace('#alt="[^"]*'.self::UUID.'[^"]*"#i', 'alt=""', (string) $html);
    }

    /** For dompdf: the current company's files referenced by the HTML as data: URIs (anything else: empty src). */
    public function inline(string $html): string
    {
        $files = StoredFile::whereIn('uuid', $this->referenced($html))->get()->keyBy('uuid');

        return (string) preg_replace_callback('#src="/api/files/('.self::UUID.')"#i', function (array $match) use ($files) {
            $file = $files[strtolower($match[1])] ?? null;
            $bytes = $file ? self::disk()->get($file->path) : null;

            return $bytes === null ? 'src=""' : 'src="data:'.$file->mime.';base64,'.base64_encode($bytes).'"';
        }, $html);
    }

    /**
     * The file behind a signed link. The signature covers uuid + company, so the lookup can trust the company
     * without a session; an inactive company's files stop loading, like its users.
     */
    public function response(string $uuid, int $companyId): StreamedResponse
    {
        abort_unless(Company::find($companyId)?->isActive(), 404);
        $file = Company::as($companyId, fn () => StoredFile::where('uuid', $uuid)->firstOrFail());

        return self::disk()->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            // Even if a "png" were something else: never rendered as a page, never runs anything.
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-site',
            // A file never changes (a new upload is a new uuid); the link itself expires.
            'Cache-Control' => 'private, max-age=3600, immutable',
        ], 'inline');
    }

    /** Link path (relative to the API URL) to show $file in an <img>, or null. */
    public function url(?StoredFile $file): ?string
    {
        return $file ? "/files/{$file->uuid}?".$this->signedQuery($file) : null;
    }

    /**
     * Sets (or, with null, clears) the image a row points to through $column (users.avatar_file_id,
     * companies.logo_file_id). The previous file is deleted: nothing else points at it.
     */
    public function replace(Model $owner, string $column, ?UploadedFile $image, string $folder): void
    {
        $old = $owner->{$column} ? StoredFile::withoutGlobalScopes()->find($owner->{$column}) : null;

        $owner->forceFill([$column => $image ? $this->store($image, $folder, auth()->user())->id : null])->save();

        if ($old) {
            $this->delete($old);
        }
    }

    public function delete(StoredFile $file): void
    {
        self::disk()->delete($file->path);
        $file->delete();
    }

    /** @return list<string> */
    private function referenced(string $html): array
    {
        preg_match_all('#/files/('.self::UUID.')#i', $html, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }
}
