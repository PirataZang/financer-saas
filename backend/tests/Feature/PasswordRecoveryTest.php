<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function requestCode(string $email): string
    {
        $message = $this->postJson('/api/auth/password/code', ['email' => $email])->assertOk()->json('message');
        $this->assertStringStartsWith('Se este e-mail tiver uma conta ativa', $message);

        $code = null;
        Notification::assertSentTo(new AnonymousNotifiable, PasswordResetCode::class, function (PasswordResetCode $n, $channels, $notifiable) use ($email, &$code) {
            $code = $n->code;

            return $notifiable->routes['mail'] === $email;
        });

        return $code;
    }

    public function test_active_user_resets_the_password_with_the_code_and_old_sessions_end(): void
    {
        $user = User::factory()->create(['email' => 'ana@x.com', 'password' => 'oldpass123']);
        $session = ['Authorization' => 'Bearer '.$this->postJson('/api/auth/login', ['email' => 'ana@x.com', 'password' => 'oldpass123'])->json('token')];
        $code = $this->requestCode('ana@x.com');

        $this->postJson('/api/auth/password/reset', ['email' => 'ana@x.com', 'code' => $code, 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertOk();

        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
        $this->getJson('/api/auth/me', $session)->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => 'ana@x.com', 'password' => 'newpass123'])->assertOk();

        // Single use.
        $this->postJson('/api/auth/password/reset', ['email' => 'ana@x.com', 'code' => $code, 'password' => 'other12345', 'password_confirmation' => 'other12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_the_answer_is_the_same_for_unknown_inactive_and_master_accounts_and_no_code_is_sent(): void
    {
        User::factory()->create(['email' => 'inativo@x.com', 'active' => false]);
        User::factory()->master()->create(['email' => 'root@x.com']);
        $known = User::factory()->create(['email' => 'ana@x.com']);

        $answers = collect(['naoexiste@x.com', 'inativo@x.com', 'root@x.com', 'ana@x.com'])
            ->map(fn ($email) => $this->postJson('/api/auth/password/code', ['email' => $email])->assertOk()->json());

        $this->assertCount(1, $answers->unique());
        Notification::assertSentTimes(PasswordResetCode::class, 1);
        $this->postJson('/api/auth/password/reset', ['email' => 'inativo@x.com', 'code' => '000000', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertJsonValidationErrors('code');
    }

    public function test_wrong_codes_burn_the_code_and_requests_per_account_are_capped(): void
    {
        User::factory()->create(['email' => 'ana@x.com']);
        $code = $this->requestCode('ana@x.com');
        $wrong = $code === '111111' ? '222222' : '111111';
        $payload = fn ($c) => ['email' => 'ana@x.com', 'code' => $c, 'password' => 'newpass123', 'password_confirmation' => 'newpass123'];

        foreach (range(1, 4) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"])->postJson('/api/auth/password/reset', $payload($wrong))->assertJsonValidationErrors('code');
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.9'])->postJson('/api/auth/password/reset', $payload($wrong))
            ->assertJsonPath('errors.code.0', 'Muitas tentativas erradas. Peça um novo código.');
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])->postJson('/api/auth/password/reset', $payload($code))->assertJsonValidationErrors('code');

        // 3 e-mails per account per 15 minutes, whatever the IP (1 already sent above).
        foreach (range(1, 4) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.2.0.{$i}"])->postJson('/api/auth/password/code', ['email' => 'ana@x.com'])->assertOk();
        }
        Notification::assertSentTimes(PasswordResetCode::class, 3);
    }

    public function test_new_password_is_validated(): void
    {
        User::factory()->create(['email' => 'ana@x.com']);
        $code = $this->requestCode('ana@x.com');

        $this->postJson('/api/auth/password/reset', ['email' => 'ana@x.com', 'code' => $code, 'password' => 'curta', 'password_confirmation' => 'curta'])
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/auth/password/reset', ['email' => 'ana@x.com', 'code' => $code, 'password' => 'newpass123', 'password_confirmation' => 'outra12345'])
            ->assertJsonValidationErrors('password');
    }
}
