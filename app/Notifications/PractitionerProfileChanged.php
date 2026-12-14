<?php

namespace App\Notifications;

use App\Models\PractitionerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A verified practitioner changed an important detail (title, qualifications, specialty). The profile stays live. */
class PractitionerProfileChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, array{0: ?string, 1: ?string}>  $changes  label => [before, after] */
    public function __construct(public PractitionerProfile $profile, public array $changes) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->profile->user->name;
        $mail = (new MailMessage)
            ->subject("Profile change to review: {$name}")
            ->greeting('Hello,')
            ->line("{$name} changed important details on their verified profile. It is still live; please check the change against their documents.");
        foreach ($this->changes as $label => [$before, $after]) {
            $mail->line("• {$label}: \"".($before ?: '—').'" → "'.($after ?: '—').'"');
        }

        return $mail->action('Review profile', route('admin.verifications.show', $this->profile));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Profile change to review: '.$this->profile->user->name.' ('.implode(', ', array_keys($this->changes)).')',
            'url' => route('admin.verifications.show', $this->profile),
            'icon' => 'alert',
        ];
    }
}
