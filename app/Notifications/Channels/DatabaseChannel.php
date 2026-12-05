<?php

namespace App\Notifications\Channels;

use App\Models\Notification;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Notifications\Channels\DatabaseChannel as BaseDatabaseChannel;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Str;

class DatabaseChannel extends BaseDatabaseChannel
{
    /**
     * Send the notification.
     */
    public function send($notifiable, BaseNotification $notification): void
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            $notifiable = $notifiable->routeNotificationFor('database');
        }

        if (! $notifiable) {
            return;
        }

        $data = $this->getData($notifiable, $notification);

        // Déterminer le destinataire "to" (email, téléphone ou ID)
        $to = $notifiable->email
            ?? $notifiable->telephone
            ?? $notifiable->telephone2
            ?? (string) $notifiable->getKey();

        // Récupérer subject et body depuis la notification si elle implémente toMail
        $subject = null;
        $body = null;
        if (method_exists($notification, 'toMail')) {
            try {
                $mailMessage = $notification->toMail($notifiable);
                $subject = $mailMessage->subject ?? null;
                $body = $this->extractBodyFromMailMessage($mailMessage);
            } catch (\Throwable) {
                // Ignore si toMail échoue
            }
        }

        $notifiable->routeNotificationFor('database')->create([
            'id' => $notification->id ?? Str::uuid(),
            'type' => get_class($notification),
            'notifiable_id' => $notifiable->getKey(),
            'notifiable_type' => get_class($notifiable),
            'channel' => 'database',
            'to' => $to,
            'subject' => $subject,
            'body' => $body,
            'data' => $data,
            'sent_at' => now(),
        ]);
    }

    /**
     * Extraire le corps du message depuis un MailMessage.
     */
    private function extractBodyFromMailMessage(\Illuminate\Notifications\Messages\MailMessage $mailMessage): ?string
    {
        // Le MailMessage stocke les lignes dans une propriété protégée
        // On utilise la réflexion pour y accéder
        try {
            $reflection = new \ReflectionClass($mailMessage);
            $linesProperty = $reflection->getProperty('lines');
            $linesProperty->setAccessible(true);
            $lines = $linesProperty->getValue($mailMessage);

            if (is_array($lines)) {
                return implode("\n", array_filter($lines, fn($line) => is_string($line)));
            }
        } catch (\Throwable) {
            // Ignore
        }
        return null;
    }
}