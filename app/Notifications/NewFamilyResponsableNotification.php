<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\DatabaseNotification;

class NewFamilyResponsableNotification extends Notification
{
    use Queueable;

    public int $familyId;
    public string $familyNom;
    public int $oldResponsableId;

    public function __construct(int $familyId, string $familyNom, int $oldResponsableId)
    {
        $this->familyId = $familyId;
        $this->familyNom = $familyNom;
        $this->oldResponsableId = $oldResponsableId;
    }

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new \App\Mail\NewFamilyResponsable($this->familyId, $this->familyNom, $this->oldResponsableId))
            ->to($notifiable->email);
    }

    public function toDatabase($notifiable): array
    {
        return [
            'type' => 'new_family_responsable',
            'title' => 'Nouvelle responsabilité familiale',
            'message' => "Vous êtes désormais responsable de la famille « {$this->familyNom} » (ID: {$this->familyId}).",
            'family_id' => $this->familyId,
            'family_nom' => $this->familyNom,
            'old_responsable_id' => $this->oldResponsableId,
            'url' => '/responsable-famille/inscriptions',
        ];
    }
}