<?php

namespace App\Http\Controllers\Pasteur;

use App\Http\Controllers\Controller;
use App\Models\ActeLiturgique;
use App\Models\ClassTransferRequest;
use App\Models\Priere;
use App\Models\PrayerMessageRead;
use App\Models\Sondage;
use App\Models\SondageView;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        // Récupérer les données de famille et classe du pasteur
        $familia = $user->family()->with('classe', 'ville')->first();
        $classe = $user->classe;

        // Statistiques et données pour l'affichage
        $familyStats = [];
        $familyData = null;

        if ($familia || $classe) {
            if ($familia) {
                $familyStats = [
                    'familyName' => $familia->nom,
                    'className' => $classe?->nom ?? $familia->classe?->nom ?? 'N/A',
                    'familyId' => $familia->id,
                ];

                $familyData = [
                    'id' => $familia->id,
                    'nom' => $familia->nom,
                    'classe_name' => $classe?->nom ?? $familia->classe?->nom ?? 'N/A',
                ];
            } elseif ($classe) {
                // Si le pasteur n'a pas de famille mais a une classe
                $familyStats = [
                    'familyName' => 'Aucune famille assignée',
                    'className' => $classe->nom,
                ];

                $familyData = [
                    'classe_name' => $classe->nom,
                ];
            }
        }


        // Unread prayer messages for pastor: prayers addressed to pastors that are unread
        $unreadPrayerCount = 0;
        $unreadCommentCount = 0;

        $receivedPrayers = \App\Support\PriereTargeting::filterVisibleForUser(
            \App\Models\Priere::query()->with('requester')->where('user_id', '!=', $user->id)->get(),
            $user
        );
        $unreadPrayerCount = \App\Models\PrayerMessageRead::where('user_id', $user->id)
            ->where('is_read', false)
            ->whereNull('comment_id')
            ->whereIn('priere_id', collect($receivedPrayers)->pluck('id'))
            ->count();

        $userPrayerIds = \App\Models\Priere::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                  ->orWhereJsonContains('destinataires_data', ['user_id' => $user->id])
                  ->orWhereJsonContains('commentaires_data', ['actor_id' => $user->id]);
            })
            ->pluck('id');

        $unreadCommentCount = \App\Models\PrayerMessageRead::where('user_id', $user->id)
            ->where('is_read', false)
            ->whereNotNull('comment_id')
            ->whereIn('priere_id', $userPrayerIds)
            ->count();

        $unreadPrayerMessagesCount = $unreadPrayerCount + $unreadCommentCount;

        return Inertia::render('Pasteur/Dashboard', [
            'role' => $user->role,
            'pendingLiturgieCount' => ActeLiturgique::query()
                ->where('statut', ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR)
                ->count(),
            'surveyBadgeCount' => Sondage::query()
                ->where('statut', 'active')
                ->whereNotIn(
                    'id',
                    SondageView::query()
                        ->where('user_id', $user->id)
                        ->select('sondage_id'),
                )
                ->count(),
            'prayerBadgeCount' => $unreadPrayerMessagesCount,
            'unreadPrayerMessagesCount' => $unreadPrayerMessagesCount,
            'pendingExternalTransfersCount' => ClassTransferRequest::where('statut', 'EN_ATTENTE_PASTEUR')
                ->where('mode_transfert', 'external')
                ->count(),
            'flashAnnouncements' => $this->buildFlashAnnouncements(),
            'familyStats' => $familyStats,
            'familyData' => $familyData,
        ]);
    }

    private function buildFlashAnnouncements()
    {
        return ActeLiturgique::query()
            ->where('est_annonce', true)
            ->whereNotNull('pasteur_id')
            ->whereIn('statut', [ActeLiturgique::STATUT_VALIDEE, ActeLiturgique::STATUT_PUBLIEE])
            ->orderByDesc('date_publication')
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get()
            ->map(function (ActeLiturgique $annonce) {
                $text = trim((string) ($annonce->details['contenu'] ?? $annonce->message ?? ''));

                if ($text === '') {
                    $text = 'Annonce paroissiale publiee.';
                }

                return [
                    'id' => $annonce->id,
                    'text' => $text,
                ];
            })
            ->values();
    }
}
