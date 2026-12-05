<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MemberEmancipated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $memberId,
        public string $memberName,
        public int $oldFamilyId,
        public string $oldFamilyName,
        public int $newFamilyId,
        public string $newFamilyName,
        public int $initiatorId,
        public string $initiatorName,
        public string $motif,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Émancipation : {$this->memberName} a créé sa propre famille")
            ->greeting("Bonjour {$notifiable->prenom},")
            ->line("{$this->memberName} a été émancipé(e) de la famille « {$this->oldFamilyName} » et a créé sa propre famille « {$this->newFamilyName} ».")
            ->line("Motif : {$this->motif}")
            ->line("Action initiée par : {$this->initiatorName}")
            ->action('Voir les détails', url('/responsable-famille/transferts'))
            ->line('Merci d\'utiliser notre application.');
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'member_emancipated',
            'member_id' => $this->memberId,
            'member_name' => $this->memberName,
            'old_family_id' => $this->oldFamilyId,
            'old_family_name' => $this->oldFamilyName,
            'new_family_id' => $this->newFamilyId,
            'new_family_name' => $this->newFamilyName,
            'initiator_id' => $this->initiatorId,
            'initiator_name' => $this->initiatorName,
            'motif' => $this->motif,
        ];
    }
}