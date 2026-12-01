<?php

namespace Tests\Feature;

use App\Models\User;
use App\Service\PermissionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->sync();
    }

    private function login(User $user, string $password = 'secret123'): array
    {
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password])->json('token');

        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_users_update_cannot_take_over_a_user_with_more_permissions(): void
    {
        $actor = User::factory()->create(['password' => 'secret123']);
        $actor->syncPermissions(['users.view', 'users.update', 'users.delete', 'users.permissions', 'imports.view', 'imports.create', 'users.create']);
        $admin = User::factory()->create(['password' => 'adminpass1']);
        $admin->syncPermissions(['users.view', 'finance.transaction.view']);
        $peer = User::factory()->create();
        $peer->syncPermissions(['users.view']);
        $headers = $this->login($actor);

        $this->putJson("/api/users/{$admin->id}", ['password' => 'hijacked123'], $headers)->assertForbidden();
        $this->deleteJson("/api/users/{$admin->id}", [], $headers)->assertForbidden();
        $this->putJson("/api/users/{$admin->id}/permissions", ['permissions' => ['users.view']], $headers)->assertForbidden();
        $this->assertTrue(Hash::check('adminpass1', $admin->fresh()->password));

        // Same route through the spreadsheet import.
        $import = $this->postJson('/api/imports/user', [
            'filename' => 'u.csv',
            'rows' => [['line' => 2, 'data' => ['name' => 'X', 'email' => $admin->email, 'password' => 'hijacked123']]],
        ], $headers)->assertCreated()->json();
        $this->getJson("/api/imports/{$import['id']}/errors", $headers)->assertJsonPath('total', 1);
        $this->assertTrue(Hash::check('adminpass1', $admin->fresh()->password));

        // A user whose permissions the actor holds stays manageable.
        $this->putJson("/api/users/{$peer->id}", ['name' => 'Ok'], $headers)->assertOk();
    }

    public function test_changing_the_password_ends_open_sessions(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $headers = $this->login($user);
        $this->getJson('/api/auth/me', $headers)->assertOk();

        $user->update(['password' => 'another123']);

        $this->getJson('/api/auth/me', $headers)->assertUnauthorized();
    }

    public function test_login_locks_an_account_after_repeated_failures_from_any_ip(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);

        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret123'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', fn ($message) => str_starts_with($message, 'Muitas tentativas'));
    }

    public function test_seeder_creates_no_demo_master_unless_asked_and_disables_a_leftover_one(): void
    {
        $leftover = User::factory()->master()->create(['email' => 'test@example.com', 'password' => '1234']);

        $this->seed(DatabaseSeeder::class);

        $this->assertFalse($leftover->fresh()->active);
        $this->assertSame(0, User::withoutGlobalScope('company')->where('email', 'exemplo@example.com')->count());
        $this->postJson('/api/auth/login', ['email' => 'test@example.com', 'password' => '1234'])->assertUnprocessable();
    }
}
