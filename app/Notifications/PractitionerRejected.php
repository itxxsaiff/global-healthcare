<?php

namespace App\Notifications;

use App\Enums\ModerationStatus;
use App\Models\PractitionerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PractitionerRejected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PractitionerProfile $profile) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $docs = $this->profile->documents()->where('status', ModerationStatus::Rejected)->get();
        $mail = (new MailMessage)
            ->subject('A few changes are needed on your profile')
            ->greeting('Hello '.$notifiable->firstName().',')
            ->line("Thanks for applying. We couldn't verify your profile yet, for this reason:")
            ->line('"'.$this->profile->rejection_reason.'"');

        if ($docs->isNotEmpty()) {
            $mail->line('Please upload a new file for:');
            foreach ($docs as $doc) {
                $mail->line('• '.$doc->type->label().' ('.$doc->original_name.'): '.$doc->note);
            }
        }

        return $mail
            ->line('Please make the changes and submit your profile again. We review resubmissions quickly.')
            ->action($docs->isNotEmpty() ? 'Upload the new files' : 'Update my profile', route('practitioner.onboarding.show', $docs->isNotEmpty() ? ['step' => 'documents'] : []));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Changes requested on your profile',
            'url' => route('practitioner.onboarding.show'),
            'icon' => 'alert',
        ];
    }
}
