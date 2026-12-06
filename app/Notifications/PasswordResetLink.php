<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetLink extends Notification
{
    public function __construct(private readonly string $token) {}

    public function via(User $user): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        $link = config('aprov.password_reset_link_base').'?'.http_build_query(['token' => $this->token, 'email' => $user->email]);
        $minutes = config('auth.passwords.users.expire');

        return (new MailMessage)
            ->subject('Crie uma senha nova na APROV')
            ->greeting("Olá, {$user->name}!")
            ->line('Recebemos um pedido para trocar a senha da sua conta na APROV.')
            ->action('Criar senha nova', $link)
            ->line("O link vale por {$minutes} minutos e só pode ser usado uma vez.")
            ->line('Se não foi você que pediu, ignore este e-mail: a sua senha continua a mesma.')
            ->salutation('Equipe APROV');
    }
}
