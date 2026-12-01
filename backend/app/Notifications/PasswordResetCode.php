<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Password recovery code (AuthService::sendPasswordCode). Queued on purpose: sending takes a while and
 * happens only when the account exists, so sending inline would let response times reveal who has one.
 */
class PasswordResetCode extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $code,
        public string $name,
        public int $minutes,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');

        return (new MailMessage)
            ->subject("{$this->code} é o seu código para redefinir a senha — {$app}")
            ->greeting("Olá, {$this->name}!")
            ->line("Recebemos um pedido para redefinir a senha da sua conta no {$app}. Use o código abaixo:")
            ->line("**{$this->code}**")
            ->line("Ele vale por {$this->minutes} minutos. Se não foi você quem pediu, ignore este e-mail: a sua senha continua a mesma.")
            ->salutation($app);
    }
}
