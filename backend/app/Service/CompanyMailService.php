<?php

namespace App\Service;

use App\Models\Company;
use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * E-mails sent on behalf of a company (Configurações › Portal do cliente › E-mail), stored encrypted in
 * companies.mail_settings. Two ways out:
 *  - default: the platform's SMTP and address, with the company's name and Reply-To its own e-mail. Works for any
 *    address (a gmail.com sender can't be sent from our server: Gmail's SPF/DMARC rejects it);
 *  - own SMTP (e.g. Gmail + app password): leaves from the company's address. If it fails, deliver() falls back to
 *    the default so a customer still gets their code.
 */
class CompanyMailService
{
    private const DEFAULTS = [
        'reply_to' => null,
        'smtp_enabled' => false,
        'smtp_host' => null,
        'smtp_port' => 587,
        'smtp_username' => null,
        'smtp_password' => null,
        'smtp_from_address' => null,
    ];

    private const PORTS = [25, 465, 587, 2525];

    public function settings(Company $company): array
    {
        return [...self::DEFAULTS, ...array_intersect_key($company->mail_settings ?? [], self::DEFAULTS)];
    }

    /** What the settings screen shows: everything but the password. */
    public function overview(Company $company): array
    {
        $settings = $this->settings($company);
        unset($settings['smtp_password']);

        return [...$settings, 'has_password' => filled($this->settings($company)['smtp_password'])];
    }

    /** A blank password keeps the stored one. */
    public function update(Company $company, array $data): array
    {
        $current = $this->settings($company);
        if (blank($data['smtp_password'] ?? null)) {
            unset($data['smtp_password']);
        }

        $company->forceFill(['mail_settings' => [...$current, ...$data]])->save();

        return $this->overview($company);
    }

    public function rules(Company $company): array
    {
        $hasPassword = filled($this->settings($company)['smtp_password']);

        return [
            'reply_to' => ['nullable', 'email', 'max:255'],
            'smtp_enabled' => ['required', 'boolean'],
            'smtp_host' => ['nullable', 'required_if:smtp_enabled,true', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.-]+$/', $this->publicHostRule(...)],
            'smtp_port' => ['nullable', 'required_if:smtp_enabled,true', 'integer', 'in:'.implode(',', self::PORTS)],
            'smtp_username' => ['nullable', 'required_if:smtp_enabled,true', 'string', 'max:255'],
            'smtp_password' => ['nullable', $hasPassword ? 'sometimes' : 'required_if:smtp_enabled,true', 'string', 'max:255'],
            'smtp_from_address' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * Sends with the company's envelope; when its own SMTP fails, once more through the platform's.
     *
     * @param  Closure(array{mailer: ?string, from: array{0: string, 1: string}, reply_to: ?string}): void  $send
     */
    public function deliver(Company $company, string $name, Closure $send): void
    {
        $envelope = $this->envelope($company, $name);

        try {
            $send($envelope);
        } catch (Throwable $e) {
            if (!$envelope['mailer']) {
                throw $e;
            }
            Log::warning('company.smtp.failed', ['company_id' => $company->id, 'error' => $e->getMessage()]);
            $send($this->envelope($company, $name, ownSmtp: false));
        }
    }

    /** "Enviar e-mail de teste": the saved settings as they are, no fallback, with an error the user can act on. */
    public function sendTest(Company $company, string $name, string $to): void
    {
        $envelope = $this->envelope($company, $name);

        // The platform's `log`/`array` mailers deliver nothing: saying "sent" would be a lie.
        if (!$envelope['mailer'] && in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['log', 'array'], true)) {
            throw ValidationException::withMessages(['smtp_enabled' => [
                'O e-mail do sistema não está configurado neste servidor (MAIL_MAILER=log): nada sai daqui. Ligue "Enviar pelo meu próprio e-mail" ou configure o SMTP do sistema.',
            ]]);
        }

        try {
            Mail::mailer($envelope['mailer'])->raw(
                "Este é um e-mail de teste de {$name}. Se chegou, os códigos do portal do cliente vão chegar também.",
                function ($message) use ($envelope, $name, $to) {
                    $message->to($to)->subject("E-mail de teste: {$name}")->from(...$envelope['from']);
                    if ($envelope['reply_to']) {
                        $message->replyTo($envelope['reply_to']);
                    }
                },
            );
        } catch (TransportExceptionInterface $e) {
            Log::warning('company.smtp.test_failed', ['company_id' => $company->id, 'error' => $e->getMessage()]);
            // Raw transport errors stay in the log: they carry server banners and internal details.
            $message = preg_match('/\b(535|534|530)\b|auth/i', $e->getMessage())
                ? 'O servidor recusou o usuário ou a senha. No Gmail, use uma senha de app (exige verificação em duas etapas).'
                : 'Não foi possível conectar ao servidor de e-mail. Confira o servidor e a porta.';
            throw ValidationException::withMessages(['smtp_host' => [$message]]);
        }
    }

    /**
     * @return array{mailer: ?string, from: array{0: string, 1: string}, reply_to: ?string}
     */
    private function envelope(Company $company, string $name, bool $ownSmtp = true): array
    {
        $settings = $this->settings($company);
        $platform = ['mailer' => null, 'from' => [config('mail.from.address'), $name], 'reply_to' => $settings['reply_to']];

        if (!$ownSmtp || !$settings['smtp_enabled']) {
            return $platform;
        }

        // Checked again at send time: the DNS may point somewhere else since it was saved.
        // ponytail: still a window between this lookup and the connection (DNS rebinding); pin the IP if that matters.
        if ($this->privateHostError($settings['smtp_host'])) {
            Log::warning('company.smtp.private_host', ['company_id' => $company->id]);

            return $platform;
        }

        $mailer = "company-{$company->id}";
        config(["mail.mailers.{$mailer}" => [
            'transport' => 'smtp',
            'scheme' => (int) $settings['smtp_port'] === 465 ? 'smtps' : 'smtp',
            'host' => $settings['smtp_host'],
            'port' => (int) $settings['smtp_port'],
            'username' => $settings['smtp_username'],
            'password' => $settings['smtp_password'],
            'timeout' => 10,
        ]]);
        Mail::purge($mailer); // a long-lived worker would keep the previous settings

        return [
            'mailer' => $mailer,
            'from' => [$settings['smtp_from_address'] ?: $settings['smtp_username'], $name],
            'reply_to' => $settings['reply_to'],
        ];
    }

    private function publicHostRule(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $error = $this->privateHostError($value)) {
            $fail($error);
        }
    }

    /** The SMTP host must resolve, and only to public addresses: never Redis, Postgres or anything on the internal network. */
    private function privateHostError(string $host): ?string
    {
        $ips = gethostbynamel($host);
        if (!$ips) {
            return 'Servidor não encontrado.';
        }

        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return 'Use o servidor SMTP do seu provedor de e-mail (endereço público).';
            }
        }

        return null;
    }
}
