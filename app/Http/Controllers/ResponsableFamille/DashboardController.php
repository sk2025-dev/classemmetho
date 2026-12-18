<?php

namespace App\Http\Controllers\ResponsableFamille;

use App\Http\Controllers\Controller;
use App\Models\ActeLiturgique;
use App\Models\ClassTransferRequest;
use App\Models\Family;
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
    ) {
    }

    public function index()
    {
        $user = Auth::user();

        // Récupérer la famille du responsable avec ses relations
        $family = Family::where('responsable_id', $user->id)
            ->with('classe', 'ville')
            ->first();

        // Statistiques de la famille
        $familyStats = [];
        $familyData = null;

        $validatedActesCount = 0;
        if ($family) {
            $members = $family->users()->get();
            $memberIds = $members->pluck('id');
            $validatedActesCount = ActeLiturgique::where(function ($query) use ($user, $memberIds) {
                $query->where('created_by', $user->id)
                    ->orWhereIn('membre_id', $memberIds);
            })
                ->whereIn('statut', ['VALIDEE', 'PUBLIEE', 'ARCHIVEE'])
                ->count();

            $familyStats = [
                'totalMembers' => $members->count(),
                'maleMembers' => $members->filter(function ($m) {
                    return $m->genre === 'M';
                })->count(),
                'femaleMembers' => $members->filter(function ($m) {
                    return $m->genre === 'F';
                })->count(),
                'familyName' => $family->nom,
                'className' => $family->classe?->nom ?? 'N/A',
                'familyId' => $family->id,
            ];

            // Données complètes de la famille
            $familyData = [
                'id' => $family->id,
                'nom' => $family->nom,
                'email' => $family->email,
                'telephone' => $family->telephone,
                'adresse' => $family->adresse,
                'ville_name' => $family->ville?->nom ?? 'N/A',
                'classe_name' => $family->classe?->nom ?? 'N/A',
                'quartier' => $family->quartier,
            ];
        }

        $flashInfoBadgeCount = ActeLiturgique::where('created_by', $user->id)
            ->where('est_annonce', true)
            ->whereNull('family_id')
            ->where('statut', ActeLiturgique::STATUT_PUBLIEE)
            ->where('vu_par_demandeur', false)
            ->count();

        // Badge pour les sacrements à corriger (retournés par le conducteur)
        $sacrementsACorrigerCount = 0;
        if ($family) {
            $memberIds = $family->users()->pluck('id');
            $sacrementsACorrigerCount = ActeLiturgique::whereIn('membre_id', $memberIds)
                ->whereNotNull('campagne_id')
                ->whereJsonContains('suivi_sacrement->etape', 'a_corriger')
                ->count();
        }

        $surveyBadgeCount = $this->sondageService
            ->getVisibleSondagesForUser($user)
            ->filter(fn (array $survey) => ($survey['statut'] ?? null) === 'Actif' && !($survey['aDejaRepondu'] ?? false))
            ->count();

        // Unread prayer messages: same logic as MembreFamille dashboard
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
        $prayerBadgeCount = $unreadPrayerMessagesCount; // backward compatibility

        // Détection rôles de classe (trésorier, marqueur présence)
        // IMPORTANT: requête directe avec eager loading pour forcer le rechargement
        // complet depuis la DB (évite le cache session sur les relations pivot)
        $user = User::with('fonction', 'fonctions')->find(Auth::id());
        // Relation classe rechargée pour l'état de la carte virtuelle du
        // dashboard (carteVirtuelleActive passe à la vue Inertia).
        $user->loadMissing('classe');
        $normalizedFonction = strtr(
            mb_strtolower(trim((string) ($user->fonction?->nom ?? ''))),
            [
                'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
                'à' => 'a', 'â' => 'a', 'ù' => 'u', 'û' => 'u',
                'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ç' => 'c',
            ],
        );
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

        $isClassTresorier = in_array($normalizedFonction, ['trésorier', 'tresorier'], true)
            || in_array('trésorier', $normalizedMultiFonctions, true)
            || in_array('tresorier', $normalizedMultiFonctions, true);

        $isClassPresenceMarker = in_array($normalizedFonction, ['marqueur de presence', 'marqueur presence'], true)
            || in_array('marqueur de presence', $normalizedMultiFonctions, true)
            || in_array('marqueur presence', $normalizedMultiFonctions, true);

        // Compter les transferts en attente pour le responsable de famille
        // EN_ATTENTE_SOURCE: demandes initiées par ce responsable
        // EN_ATTENTE_ACCUEIL: demandes où la famille cible est celle du responsable
        $pendingTransfers = 0;
        if ($family) {
            $pendingTransfers = ClassTransferRequest::where(function ($query) use ($user, $family) {
                $query->where('createur_id', $user->id)
                    ->where('statut', 'EN_ATTENTE_SOURCE');
            })->orWhere(function ($query) use ($family) {
                $query->where('target_family_id', $family->id)
                    ->where('statut', 'EN_ATTENTE_ACCUEIL');
            })->count();
        }

        // Compter les demandes de secrétariat en attente (si l'utilisateur est secrétaire)
        $secretariatPendingCount = 0;
        if ($user->is_secretariat) {
            $secretariatPendingCount = \App\Models\ActeLiturgique::annonces()
                ->whereIn('statut', [\App\Models\ActeLiturgique::STATUT_VALIDEE, \App\Models\ActeLiturgique::STATUT_PUBLIEE])
                ->count();
        }

        return Inertia::render('ResponsableFamille/Dashboard', [
            'role' => $user->role,
            'familyStats' => $familyStats,
            'familyData' => $familyData,
            'validatedActesCount' => $validatedActesCount,
            'flashInfoBadgeCount' => $flashInfoBadgeCount,
            'surveyBadgeCount' => $surveyBadgeCount,
            'prayerBadgeCount' => $prayerBadgeCount,
            'unreadPrayerMessagesCount' => $unreadPrayerMessagesCount,
            'sacrementsACorrigerCount' => $sacrementsACorrigerCount,
            'flashAnnouncements' => $this->buildFlashAnnouncements(),
            'isClassTresorier' => $isClassTresorier,
            'isClassPresenceMarker' => $isClassPresenceMarker,
            'pendingTransfers' => $pendingTransfers,
            'secretariatPendingCount' => $secretariatPendingCount,
            'carteVirtuelleActive' => (bool) $user->classe?->carte_virtuelle_active,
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
