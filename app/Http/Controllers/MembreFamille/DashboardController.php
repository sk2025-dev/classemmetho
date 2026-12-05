<?php

namespace App\Http\Controllers\MembreFamille;

use App\Http\Controllers\Controller;
use App\Models\ActeLiturgique;
use App\Models\Priere;
use App\Models\PrayerMessageRead;
use App\Models\User;
use App\Services\SondageService;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __construct(
        private readonly SondageService $sondageService,
    ) {}

    public function index()
    {
        $user = Auth::user();
        // IMPORTANT: requête directe avec eager loading pour forcer le rechargement
        // complet depuis la DB (évite le cache session sur les relations pivot)
        $user = User::with('family', 'classe', 'fonction', 'fonctions')->find(Auth::id());
        $isClassTresorier = in_array(
            mb_strtolower(trim((string) ($user->fonction?->nom ?? ''))),
            ['trésorier', 'tresorier'],
            true,
        );
        $normalizedFonction = strtr(
            mb_strtolower(trim((string) ($user->fonction?->nom ?? ''))),
            [
                'é' => 'e',
                'è' => 'e',
                'ê' => 'e',
                'ë' => 'e',
                'à' => 'a',
                'â' => 'a',
                'ù' => 'u',
                'û' => 'u',
                'î' => 'i',
                'ï' => 'i',
                'ô' => 'o',
                'ö' => 'o',
                'ç' => 'c',
            ],
        );
        // Vérifier aussi les fonctions multiples (pivot table)
        $normalizedMultiFonctions = $user->fonctions->map(function ($f) {
            return strtr(
                mb_strtolower(trim((string) $f->nom)),
                [
                    'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
                    'à' => 'a', 'â' => 'a', 'ù' => 'u', 'û' => 'u',
                    'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ç' => 'c',
                ]
            );
        })->toArray();
        $isClassPresenceMarker = in_array(
            $normalizedFonction,
            ['marqueur de presence', 'marqueur presence'],
            true
        ) || in_array('marqueur de presence', $normalizedMultiFonctions, true) || in_array('marqueur presence', $normalizedMultiFonctions, true);

        // Trésorier : vérifier aussi les fonctions multiples (pivot)
        $isClassTresorier = $isClassTresorier || in_array('trésorier', $normalizedMultiFonctions, true) || in_array('tresorier', $normalizedMultiFonctions, true);
        $surveyBadgeCount = $user
            ? $this->sondageService
            ->getVisibleSondagesForUser($user)
            ->filter(fn(array $survey) => ($survey['statut'] ?? null) === 'Actif' && !($survey['aDejaRepondu'] ?? false))
            ->count()
            : 0;
        $prayerBadgeCount = $user
            ? Priere::query()
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->whereIn('statut', ['Transmise', 'En priere', 'Exaucement partage'])
                    ->orWhereNotNull('vue_le')
                    ->orWhereNotNull('prise_en_priere_le')
                    ->orWhereNotNull('exaucee_le');
            })
            ->count()
            : 0;

        $unreadPrayerCount = 0;
        $unreadCommentCount = 0;
        if ($user) {
            // Unread prayers: user is recipient (not author) and prayer is visible to them
            $receivedPrayers = \App\Support\PriereTargeting::filterVisibleForUser(
                \App\Models\Priere::query()->with('requester')->where('user_id', '!=', $user->id)->get(),
                $user
            );
            $unreadPrayerCount = \App\Models\PrayerMessageRead::where('user_id', $user->id)
                ->where('is_read', false)
                ->whereNull('comment_id') // Only direct prayer messages, not comments
                ->whereIn('priere_id', collect($receivedPrayers)->pluck('id'))
                ->count();

            // Unread comments in threads where user participates
            // Use JSON queries since destinataires_data and commentaires_data are JSON columns, not Eloquent relationships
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
        }

        $unreadPrayerMessagesCount = $unreadPrayerCount + $unreadCommentCount;

        // Compter les demandes de secrétariat en attente (si l'utilisateur est secrétaire)
        $secretariatPendingCount = 0;
        if ($user->is_secretariat) {
            $secretariatPendingCount = \App\Models\ActeLiturgique::annonces()
                ->whereIn('statut', [\App\Models\ActeLiturgique::STATUT_VALIDEE, \App\Models\ActeLiturgique::STATUT_PUBLIEE])
                ->count();
        }

        return Inertia::render('MembreFamille/Dashboard', [
            'role' => $user->role,
            'isClassTresorier' => $isClassTresorier,
            'isClassPresenceMarker' => $isClassPresenceMarker,
            'surveyBadgeCount' => $surveyBadgeCount,
            'prayerBadgeCount' => $prayerBadgeCount,
            'unreadPrayerMessagesCount' => $unreadPrayerMessagesCount,
            'familyName' => $user->family?->nom,
            'classeLabel' => $user->classe?->nom,
            'flashAnnouncements' => ActeLiturgique::query()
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
                ->values(),
            'secretariatPendingCount' => $secretariatPendingCount,
        ]);
    }
}
