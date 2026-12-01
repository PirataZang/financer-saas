<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One-time login code of the Portal do cliente (PortalService::sendCode), sent on behalf of the company. */
class PortalCode extends Notification
{
    /**
     * @param  array{mailer: ?string, from: array{0: string, 1: string}, reply_to: ?string}  $envelope  CompanyMailService
     */
    public function __construct(
        public string $code,
        public string $companyName,
        public int $minutes,
        public array $envelope,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->from(...$this->envelope['from'])
            ->subject("{$this->code} é o seu código de acesso — {$this->companyName}")
            ->greeting("Olá, {$notifiable->name}!")
            ->line("Use o código abaixo para entrar no portal do cliente de {$this->companyName}:")
            ->line("**{$this->code}**")
            ->line("Ele vale por {$this->minutes} minutos. Se não foi você quem pediu, ignore este e-mail.")
            ->salutation($this->companyName);

        if ($this->envelope['reply_to']) {
            $message->replyTo($this->envelope['reply_to'], $this->companyName);
        }

        return $this->envelope['mailer'] ? $message->mailer($this->envelope['mailer']) : $message;
    }
}
