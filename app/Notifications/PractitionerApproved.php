<?php

namespace App\Notifications;

use App\Models\PractitionerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when admin approves the documents. The plan was chosen (and paid) at submit, so
 * the profile is usually live straight away; if a paid plan isn't paid yet, it says so.
 */
class PractitionerApproved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PractitionerProfile $profile, public bool $live = true, public bool $reverified = false) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Congratulations, '.$notifiable->firstName().'!');

        if ($this->reverified) {
            return $mail->subject('Your profile has been re-verified')
                ->line('Our team has checked your changes and your profile is verified again.')
                ->action('View your profile', route('practitioners.show', $this->profile));
        }

        if ($this->live) {
            return $mail->subject("You're verified. Your profile is live")
                ->line('Our team has checked your documents. Your profile is now public and patients can book you.')
                ->line('Tip: keep your online hours up to date so patients see the right times.')
                ->action('View your profile', route('practitioners.show', $this->profile));
        }

        return $mail->subject("You're verified. One step left to go live")
            ->line('Our team has checked your documents and your profile is verified.')
            ->line('Your plan payment has not been completed yet. As soon as your plan is active, your profile goes public.')
            ->action('Complete your plan', route('practitioner.membership.show'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->reverified ? 'Your profile has been re-verified.' : ($this->live ? "You're verified. Your profile is live." : "You're verified. Complete your plan to go live."),
            'url' => $this->live ? route('practitioners.show', $this->profile) : route('practitioner.membership.show'),
            'icon' => 'badge-check',
        ];
    }
}
