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

class UserAvatarTest extends TestCase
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

    /** @return array{0: User, 1: array<string, string>} */
    private function login(array $permissions = ['users.view', 'users.update']): array
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $user->syncPermissions($permissions);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret123'])->json('token');

        return [$user, ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']];
    }

    private function image(string $name = 'foto.png', ?string $content = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($path, $content ?? base64_decode(self::PNG));

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_photo_is_stored_per_company_shown_everywhere_and_replacing_it_deletes_the_old_one(): void
    {
        [$me, $headers] = $this->login();
        $target = User::factory()->create();

        $url = $this->post("/api/users/{$target->id}/avatar", ['image' => $this->image()], $headers)->assertOk()->json('avatar_url');
        $first = StoredFile::sole();
        $this->assertMatchesRegularExpression('#^companies/1/avatars/#', $first->path);
        $this->assertStringStartsWith("/files/{$first->uuid}?", $url);
        $this->get('/api'.$url)->assertOk()->assertHeader('Content-Type', 'image/png');

        $listed = collect($this->getJson('/api/users', $headers)->json('data'))->firstWhere('id', $target->id);
        $this->assertSame($url, $listed['avatar_url'], 'mesmo link na mesma hora: o navegador usa o cache');
        $this->assertArrayNotHasKey('avatar_file_id', $listed);
        $this->assertArrayNotHasKey('avatar', $listed);

        $this->post("/api/users/{$target->id}/avatar", ['image' => $this->image()], $headers)->assertOk();
        $this->assertModelMissing($first);
        Storage::disk('files-test')->assertMissing($first->path);

        $this->deleteJson("/api/users/{$target->id}/avatar", [], $headers)->assertOk()->assertJson(['avatar_url' => null]);
        $this->assertSame(0, StoredFile::count());
        $this->assertSame([], Storage::disk('files-test')->allFiles());

        // Own photo shows in the header (/auth/me).
        $this->post("/api/users/{$me->id}/avatar", ['image' => $this->image()], $headers)->assertOk();
        $this->assertNotNull($this->getJson('/api/auth/me', $headers)->json('avatar_url'));
    }

    public function test_only_who_can_edit_the_user_and_only_real_images(): void
    {
        [, $headers] = $this->login();
        $target = User::factory()->create();
        $admin = User::factory()->create();
        $admin->syncPermissions(['users.view', 'users.update', 'users.delete']);
        $master = User::factory()->master()->create();

        $this->post("/api/users/{$target->id}/avatar", ['image' => $this->image('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')], $headers)
            ->assertUnprocessable();
        $this->post("/api/users/{$target->id}/avatar", ['image' => $this->image('fake.png', '<html></html>')], $headers)->assertUnprocessable();
        $this->post("/api/users/{$admin->id}/avatar", ['image' => $this->image()], $headers)->assertForbidden();
        $this->post("/api/users/{$master->id}/avatar", ['image' => $this->image()], $headers)->assertForbidden();

        [, $viewer] = $this->login(['users.view']);
        $this->post("/api/users/{$target->id}/avatar", ['image' => $this->image()], $viewer)->assertForbidden();

        $this->assertSame(0, StoredFile::count());
    }

    public function test_the_file_id_never_comes_from_the_request_and_deleting_the_user_deletes_the_photo(): void
    {
        [, $headers] = $this->login(['users.view', 'users.update', 'users.delete']);
        $target = User::factory()->create();
        $this->post("/api/users/{$target->id}/avatar", ['image' => $this->image()], $headers)->assertOk();
        $file = StoredFile::sole();

        $other = User::factory()->create();
        $this->putJson("/api/users/{$other->id}", ['avatar_file_id' => $file->id], $headers)->assertOk();
        $this->assertNull($other->fresh()->avatar_file_id);

        $this->deleteJson("/api/users/{$target->id}", [], $headers)->assertOk();
        $this->assertModelMissing($file);
        Storage::disk('files-test')->assertMissing($file->path);
    }
}
