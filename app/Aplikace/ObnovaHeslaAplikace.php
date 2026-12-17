<?php

namespace App\Aplikace;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Odkaz na nové heslo pro uživatele mobilní aplikace (POST /api/v1/zapomenute-heslo). */
class ObnovaHeslaAplikace extends Notification
{
    public function __construct(public string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $odkaz = route('obnova-hesla', ['token' => $this->token, 'email' => $notifiable->email]);
        $hodin = intdiv((int) config('auth.passwords.users.expire', 1440), 60);

        return (new MailMessage)
            ->subject(__('api.heslo.mail.predmet', ['name' => config('app.name')]))
            ->greeting(__('api.heslo.mail.pozdrav'))
            ->line(__('api.heslo.mail.uvod', ['name' => config('app.name')]))
            ->action(__('api.heslo.mail.tlacitko'), $odkaz)
            ->line(trans_choice('api.heslo.mail.platnost', $hodin, ['pocet' => $hodin]))
            ->salutation(__('api.heslo.mail.podpis', ['name' => config('app.name')]));
    }
}
