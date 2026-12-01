<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\PortalCode;
use App\Service\CompanyMailService;
use App\Service\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class PortalMailTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->sync();
        Notification::fake();
        config(['mail.from.address' => 'nao-responda@plataforma.com']);
        $this->company = Company::find(Company::DEFAULT_ID);
        $this->company->update(['trade_name' => 'Jair Madeiras']);
    }

    private function headers(array $permissions = ['settings.portal']): array
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $user->syncPermissions($permissions);
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'secret123'])->json('token');

        return ['Authorization' => "Bearer {$token}"];
    }

    private function smtp(array $overrides = []): array
    {
        return ['reply_to' => 'jairmadeiras@gmail.com', 'smtp_enabled' => true, 'smtp_host' => '8.8.8.8', 'smtp_port' => 587,
            'smtp_username' => 'jairmadeiras@gmail.com', 'smtp_password' => 'abcd efgh ijkl mnop', ...$overrides];
    }

    public function test_portal_code_comes_from_the_platform_with_the_company_name_and_reply_to(): void
    {
        $customer = Customer::factory()->create(['email' => 'cliente@x.com', 'active' => true]);
        $this->putJson('/api/settings/portal/mail', ['reply_to' => 'jairmadeiras@gmail.com', 'smtp_enabled' => false], $this->headers())->assertOk();

        $this->postJson("/api/portal/{$this->company->portalSlug()}/code", ['email' => 'cliente@x.com'])->assertOk();

        Notification::assertSentTo($customer, PortalCode::class, function (PortalCode $n) use ($customer) {
            $mail = $n->toMail($customer);

            return $mail->from === ['nao-responda@plataforma.com', 'Jair Madeiras']
                && $mail->replyTo === [['jairmadeiras@gmail.com', 'Jair Madeiras']]
                && $mail->mailer === null;
        });
    }

    public function test_own_smtp_sends_from_the_company_address_and_the_password_never_leaves(): void
    {
        $headers = $this->headers();
        $saved = $this->putJson('/api/settings/portal/mail', $this->smtp(), $headers)->assertOk()->json();

        $this->assertTrue($saved['has_password']);
        $this->assertArrayNotHasKey('smtp_password', $saved);
        $this->assertStringNotContainsString('abcd', (string) DB::table('companies')->where('id', $this->company->id)->value('mail_settings'));
        $this->assertStringNotContainsString('abcd', $this->getJson('/api/auth/me', $headers)->getContent());
        $this->assertStringNotContainsString('abcd', $this->getJson('/api/settings/company', $this->headers(['settings.company']))->getContent());

        // A blank password keeps the stored one.
        $this->putJson('/api/settings/portal/mail', $this->smtp(['smtp_password' => '', 'smtp_port' => 465]), $headers)->assertOk();
        $this->assertSame('abcd efgh ijkl mnop', app(CompanyMailService::class)->settings($this->company->fresh())['smtp_password']);

        $customer = Customer::factory()->create(['email' => 'cliente@x.com', 'active' => true]);
        $this->postJson("/api/portal/{$this->company->portalSlug()}/code", ['email' => 'cliente@x.com'])->assertOk();
        Notification::assertSentTo($customer, PortalCode::class, function (PortalCode $n) use ($customer) {
            $mail = $n->toMail($customer);

            return $mail->from === ['jairmadeiras@gmail.com', 'Jair Madeiras']
                && $mail->mailer === "company-{$this->company->id}"
                && config("mail.mailers.company-{$this->company->id}.scheme") === 'smtps';
        });
    }

    public function test_smtp_host_on_the_internal_network_is_refused(): void
    {
        $headers = $this->headers();

        foreach (['127.0.0.1', '10.0.0.5', '172.18.0.3', '192.168.1.10', '169.254.169.254', 'localhost'] as $host) {
            $this->putJson('/api/settings/portal/mail', $this->smtp(['smtp_host' => $host]), $headers)
                ->assertUnprocessable()->assertJsonValidationErrors('smtp_host');
        }
        $this->putJson('/api/settings/portal/mail', $this->smtp(['smtp_port' => 6379]), $headers)->assertJsonValidationErrors('smtp_port');
        $this->putJson('/api/settings/portal/mail', $this->smtp(['smtp_password' => null]), $headers)->assertJsonValidationErrors('smtp_password');
    }

    public function test_a_failing_own_smtp_falls_back_to_the_platform(): void
    {
        $this->company->forceFill(['mail_settings' => $this->smtp()])->save();
        $envelopes = [];

        app(CompanyMailService::class)->deliver($this->company, 'Jair Madeiras', function (array $envelope) use (&$envelopes) {
            $envelopes[] = $envelope;
            if ($envelope['mailer']) {
                throw new RuntimeException('535 auth failed');
            }
        });

        $this->assertCount(2, $envelopes);
        $this->assertSame(['nao-responda@plataforma.com', 'Jair Madeiras'], $envelopes[1]['from']);
        $this->assertSame('jairmadeiras@gmail.com', $envelopes[1]['reply_to']);
    }

    public function test_the_test_email_does_not_claim_success_when_the_platform_mailer_delivers_nothing(): void
    {
        $headers = $this->headers();
        $this->putJson('/api/settings/portal/mail', ['reply_to' => 'jairmadeiras@gmail.com', 'smtp_enabled' => false], $headers)->assertOk();

        foreach (['log', 'array'] as $mailer) {
            config(['mail.default' => $mailer]);
            $this->postJson('/api/settings/portal/mail/test', [], $headers)
                ->assertUnprocessable()
                ->assertJsonPath('errors.smtp_enabled.0', fn ($message) => str_contains($message, 'nada sai daqui'));
        }
    }

    public function test_needs_the_portal_settings_permission(): void
    {
        $headers = $this->headers(['settings.company']);

        $this->getJson('/api/settings/portal/mail', $headers)->assertForbidden();
        $this->putJson('/api/settings/portal/mail', $this->smtp(), $headers)->assertForbidden();
        $this->postJson('/api/settings/portal/mail/test', [], $headers)->assertForbidden();
    }
}
