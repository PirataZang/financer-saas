<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Document;
use App\Models\StoredFile;
use App\Models\User;
use App\Service\DocumentService;
use App\Service\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FileStorageTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 transparent PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->sync();
        config(['filesystems.files' => 'files-test']);
        Storage::fake('files-test');
        Company::find(Company::DEFAULT_ID)->forceFill(['token' => Str::random(40)])->save();
    }

    private function headers(array $permissions = ['documents.view', 'documents.update'], ?Company $company = null): array
    {
        // Created inside the company: BelongsToCompany takes the current one over ->for().
        $company ??= Company::find(Company::DEFAULT_ID);
        $user = Company::as($company->id, fn () => User::factory()->create(['password' => 'secret123']));
        $user->syncPermissions($permissions);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret123'])->json('token');

        return ['Authorization' => "Bearer {$token}"];
    }

    private function png(string $name = 'logo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    /** A real upload (MIME read from the bytes), not UploadedFile::fake(), which reports it from the name. */
    private function realUpload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function upload(array $headers, ?UploadedFile $file = null)
    {
        return $this->post('/api/documents/images', ['image' => $file ?? $this->png()], [...$headers, 'Accept' => 'application/json']);
    }

    public function test_upload_goes_under_the_company_prefix_and_is_served_only_through_a_valid_signed_link(): void
    {
        $uploaded = $this->upload($this->headers())->assertCreated()->json();
        $file = StoredFile::where('uuid', $uploaded['uuid'])->sole();

        $this->assertMatchesRegularExpression('#^companies/1/documents/[0-9a-f-]{36}\.png$#', $file->path);
        Storage::disk('files-test')->assertExists($file->path);
        $this->assertArrayNotHasKey('path', $file->toArray());

        $url = "/api/files/{$uploaded['uuid']}?{$uploaded['query']}";
        $response = $this->get($url)->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));

        // No signature, a tampered company, or an expired link: refused.
        $this->get("/api/files/{$uploaded['uuid']}")->assertForbidden();
        $this->get(str_replace('company=1', 'company=2', $url))->assertForbidden();
        $this->travel(4)->hours();
        $this->get($url)->assertForbidden();
    }

    public function test_another_company_never_reaches_the_file_even_by_pasting_its_uuid(): void
    {
        $uploaded = $this->upload($this->headers())->assertCreated()->json();

        $other = Company::create(['name' => 'Outra']);
        $other->forceFill(['token' => Str::random(40)])->save();
        $otherHeaders = $this->headers(['documents.view', 'documents.create', 'documents.update', 'documents.emit'], $other);

        $id = $this->postJson('/api/documents', [
            'name' => 'Roubo', 'content' => "<p><img src=\"/api/files/{$uploaded['uuid']}\" alt=\"\"></p>",
        ], $otherHeaders)->assertCreated()->json('id');

        // No signed link for a uuid of another company, and the PDF doesn't embed its bytes.
        $this->assertSame($other->id, Company::as($other->id, fn () => Document::findOrFail($id))->company_id);
        $this->assertSame([], $this->getJson("/api/documents/{$id}", $otherHeaders)->json('files'));
        $html = Company::as($other->id, fn () => app(DocumentService::class)->render(Document::findOrFail($id)));
        $this->assertStringNotContainsString('base64', $html);
    }

    public function test_saving_keeps_a_stable_reference_and_the_pdf_embeds_the_image(): void
    {
        $headers = $this->headers(['documents.view', 'documents.create', 'documents.update']);
        $uploaded = $this->upload($headers)->json();
        $signed = "http://localhost:5175/financial-bot/api/files/{$uploaded['uuid']}?{$uploaded['query']}";

        $doc = $this->postJson('/api/documents', ['name' => 'Com logo', 'content' => "<p><img src=\"{$signed}\" alt=\"\"></p>"], $headers)
            ->assertCreated()->json();

        $this->assertStringContainsString("src=\"/api/files/{$uploaded['uuid']}\"", $doc['content']);
        $this->assertStringNotContainsString('signature', $doc['content'], 'nem no src nem no alt');
        $this->assertArrayHasKey($uploaded['uuid'], $this->getJson("/api/documents/{$doc['id']}", $headers)->json('files'));

        $html = app(DocumentService::class)->render(Document::findOrFail($doc['id']));
        $this->assertStringContainsString('src="data:image/png;base64,'.self::PNG.'"', $html);
    }

    public function test_only_real_raster_images_from_users_who_can_edit_documents(): void
    {
        $headers = $this->headers();

        $this->upload($headers, $this->realUpload('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'))
            ->assertUnprocessable();
        $this->upload($headers, $this->realUpload('fake.png', '<html><script>alert(1)</script></html>'))
            ->assertUnprocessable();
        $this->upload($headers, $this->realUpload('real.png', base64_decode(self::PNG)))->assertCreated();
        StoredFile::query()->delete();
        $this->upload($headers, UploadedFile::fake()->create('big.png', 6000, 'image/png'))->assertUnprocessable();

        $this->upload($this->headers(['documents.view']))->assertForbidden();
        $this->assertSame(0, StoredFile::count());
    }

    public function test_an_inactive_company_stops_serving_its_files(): void
    {
        $uploaded = $this->upload($this->headers())->json();
        Company::find(Company::DEFAULT_ID)->revokeToken();

        $this->get("/api/files/{$uploaded['uuid']}?{$uploaded['query']}")->assertNotFound();
    }
}
