<?php

namespace App\Notifications;

use App\Enums\OneTimePasswordPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Delivers a one-time code. Sent synchronously (not ShouldQueue) because the
 * user is waiting on the page for it. Add an SMS channel in via() if needed.
 */
class OneTimePasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $code,
        public OneTimePasswordPurpose $purpose,
        public int $ttl,
    ) {}

    /**
     * @param  mixed  $notifiable
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $isLogin = $this->purpose === OneTimePasswordPurpose::Login;

        $url = $isLogin
            ? route('verification.two-factor.code')
            : route('otp.challenge', $this->purpose);

        return (new MailMessage)
            ->subject($isLogin ? 'Your login code' : 'Your confirmation code')
            ->greeting('Hello '.$notifiable->name)
            ->line('Use this code to '.$this->purpose->label().': '.$this->code)
            ->action('Enter the code', $url)
            ->line('The code expires in '.$this->ttl.' minutes.')
            ->line('If this wasn\'t you, we recommend changing your password immediately.');
    }
}
