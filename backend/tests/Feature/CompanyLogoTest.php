<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\StoredFile;
use App\Models\User;
use App\Service\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanyLogoTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->sync();
        config(['filesystems.files' => 'files-test']);
        Storage::fake('files-test');
        Company::find(Company::DEFAULT_ID)->forceFill(['token' => Str::random(40)])->save();
    }

    private function headers(array $permissions = ['settings.company']): array
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $user->syncPermissions($permissions);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret123'])->json('token');

        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    private function image(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'logo');
        file_put_contents($path, base64_decode(self::PNG));

        return new UploadedFile($path, 'logo.png', null, null, true);
    }

    public function test_logo_shows_in_the_session_and_the_portal_and_replacing_it_deletes_the_old_one(): void
    {
        $headers = $this->headers();

        $url = $this->post('/api/settings/company/logo', ['image' => $this->image()], $headers)->assertOk()->json('logo_url');
        $first = StoredFile::sole();
        $this->assertMatchesRegularExpression('#^companies/1/logos/#', $first->path);
        $this->get('/api'.$url)->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->assertSame($url, $this->getJson('/api/settings/company', $headers)->json('logo_url'));
        $this->assertSame($url, $this->getJson('/api/auth/me', $headers)->json('company.logo_url'));
        $this->assertArrayNotHasKey('logo_file_id', $this->getJson('/api/settings/company', $headers)->json());

        // Portal login screen, before anyone logs in.
        $slug = Company::find(Company::DEFAULT_ID)->portalSlug();
        $this->assertSame($url, $this->getJson("/api/portal/{$slug}")->json('logo_url'));

        $this->post('/api/settings/company/logo', ['image' => $this->image()], $headers)->assertOk();
        $this->assertModelMissing($first);
        Storage::disk('files-test')->assertMissing($first->path);

        $this->deleteJson('/api/settings/company/logo', [], $headers)->assertOk()->assertJson(['logo_url' => null]);
        $this->assertSame(0, StoredFile::count());
        $this->assertSame([], Storage::disk('files-test')->allFiles());
    }

    public function test_needs_settings_company_and_the_file_id_never_comes_from_the_request(): void
    {
        $this->post('/api/settings/company/logo', ['image' => $this->image()], $this->headers(['settings.portal']))->assertForbidden();
        $this->assertSame(0, StoredFile::count());

        $headers = $this->headers();
        $this->post('/api/settings/company/logo', ['image' => $this->image()], $headers)->assertOk();
        $other = Company::create(['name' => 'Outra']);

        // An id in the payload is ignored (not fillable).
        $this->putJson('/api/settings/company', ['name' => 'Empresa', 'logo_file_id' => 999], $headers)->assertOk();
        $this->assertSame(StoredFile::sole()->id, Company::find(Company::DEFAULT_ID)->logo_file_id);
        $this->assertNull($other->fresh()->logo_file_id);
    }
}
