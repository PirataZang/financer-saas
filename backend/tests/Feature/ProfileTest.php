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

class ProfileTest extends TestCase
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
    private function login(bool $master = false): array
    {
        $user = ($master ? User::factory()->master() : User::factory())->create(['password' => 'secret123']);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret123'])->json('token');

        return [$user, ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json']];
    }

    private function image(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($path, base64_decode(self::PNG));

        return new UploadedFile($path, 'foto.png', null, null, true);
    }

    public function test_anyone_changes_their_own_name_and_photo_without_permissions(): void
    {
        [$user, $headers] = $this->login();
        $this->assertSame([], $user->permissionKeys());

        $this->putJson('/api/profile', ['name' => 'Novo Nome'], $headers)->assertOk()->assertJson(['name' => 'Novo Nome']);

        $url = $this->post('/api/profile/avatar', ['image' => $this->image()], $headers)->assertOk()->json('avatar_url');
        $this->assertNotNull($url);
        $this->assertSame($url, $this->getJson('/api/auth/me', $headers)->json('avatar_url'));

        $this->deleteJson('/api/profile/avatar', [], $headers)->assertOk()->assertJson(['avatar_url' => null]);
        $this->assertSame(0, StoredFile::count());
    }

    public function test_profile_never_changes_email_status_or_permissions(): void
    {
        [$user, $headers] = $this->login();

        $this->putJson('/api/profile', [
            'name' => 'X', 'email' => 'outro@x.com', 'active' => false, 'master' => true, 'permissions' => ['users.delete'],
        ], $headers)->assertOk();

        $fresh = $user->fresh();
        $this->assertSame($user->email, $fresh->email);
        $this->assertTrue($fresh->active);
        $this->assertFalse($fresh->master);
        $this->assertSame([], $fresh->permissionKeys());
    }

    public function test_new_password_needs_the_current_one_and_keeps_this_session(): void
    {
        [$user, $headers] = $this->login();

        $this->putJson('/api/profile', ['name' => 'X', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson('/api/profile', ['name' => 'X', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1', 'current_password' => 'errada123'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->putJson('/api/profile', ['name' => 'X', 'password' => 'novasenha1', 'password_confirmation' => 'outra1234', 'current_password' => 'secret123'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->putJson('/api/profile', ['name' => 'X', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1', 'current_password' => 'secret123'], $headers)
            ->assertOk();

        $this->getJson('/api/auth/me', $headers)->assertOk();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret123'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'novasenha1'])->assertOk();
    }

    public function test_a_master_changes_name_and_photo_but_never_the_password_here(): void
    {
        [$master, $headers] = $this->login(master: true);

        $this->putJson('/api/profile', ['name' => 'Master Novo'], $headers)->assertOk();
        $this->post('/api/profile/avatar', ['image' => $this->image()], $headers)->assertOk();
        $this->putJson('/api/profile', ['name' => 'Master Novo', 'password' => 'novasenha1', 'password_confirmation' => 'novasenha1', 'current_password' => 'secret123'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertSame('Master Novo', $master->fresh()->name);
        $this->assertNotNull($master->fresh()->avatar_file_id);
    }
}
