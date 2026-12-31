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
        // A device login code goes into the app asking for it, so it has no page to link to.
        $url = match (true) {
            $this->purpose === OneTimePasswordPurpose::Login => route('verification.two-factor.code'),
            $this->purpose->isStepUp() => route('otp.challenge', $this->purpose),
            default => null,
        };

        return (new MailMessage)
            ->subject($this->purpose->isStepUp() ? 'Your confirmation code' : 'Your login code')
            ->greeting('Hello '.$notifiable->name)
            ->line('Use this code to '.$this->purpose->label().': '.$this->code)
            ->when($url, fn (MailMessage $mail) => $mail->action('Enter the code', $url))
            ->line('The code expires in '.$this->ttl.' minutes.')
            ->line('If this wasn\'t you, we recommend changing your password immediately.');
    }
}
