<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MemberAttachedToFamily extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $memberId,
        public string $memberName,
        public int $oldFamilyId,
        public string $oldFamilyName,
        public int $newFamilyId,
        public string $newFamilyName,
        public int $newResponsableId,
        public string $newResponsableName,
        public int $initiatorId,
        public string $initiatorName,
        public string $motifType,
        public ?string $autreMotif,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $motifLabel = match ($this->motifType) {
            'mariage' => 'Mariage',
            'regroupement' => 'Regroupement familial',
            'autre' => 'Autre : ' . ($this->autreMotif ?? '—'),
            default => $this->motifType,
        };

        return (new MailMessage)
            ->subject("Rattachement : {$this->memberName} a rejoint la famille « {$this->newFamilyName} »")
            ->greeting("Bonjour {$notifiable->prenom},")
            ->line("{$this->memberName} a été rattaché(e) à la famille « {$this->newFamilyName} » (responsable : {$this->newResponsableName}).")
            ->line("Ancienne famille : {$this->oldFamilyName}")
            ->line("Motif : {$motifLabel}")
            ->line("Action initiée par : {$this->initiatorName}")
            ->action('Voir les détails', url('/responsable-famille/transferts'))
            ->line('Merci d\'utiliser notre application.');
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'member_attached',
            'member_id' => $this->memberId,
            'member_name' => $this->memberName,
            'old_family_id' => $this->oldFamilyId,
            'old_family_name' => $this->oldFamilyName,
            'new_family_id' => $this->newFamilyId,
            'new_family_name' => $this->newFamilyName,
            'new_responsable_id' => $this->newResponsableId,
            'new_responsable_name' => $this->newResponsableName,
            'initiator_id' => $this->initiatorId,
            'initiator_name' => $this->initiatorName,
            'motif_type' => $this->motifType,
            'autre_motif' => $this->autreMotif,
        ];
    }
}