<?php

namespace App\Http\Controllers\MembreFamille\Prieres;

use App\Http\Controllers\Controller;
use App\Models\Priere;
use App\Models\PrayerMessageRead;
use App\Models\User;
use App\Support\PrierePresenter;
use App\Support\PriereTargeting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PrieresController extends Controller
{
    public function index(): Response
    {
        $user = Auth::user();

        return Inertia::render('MembreFamille/Prieres/Index', [
            'authUser' => [
                'id' => $user?->id,
                'nom' => $user?->nom,
                'prenom' => $user?->prenom,
                'classe_id' => $user?->classe_id,
            ],
            'targeting' => $user ? PriereTargeting::availableTargetsForMember($user) : null,
            'prayerRequests' => $user
                ? Priere::query()
                    ->with('requester')
                    ->where('user_id', $user->id)
                    ->latest()
                    ->get()
                    ->map(function (Priere $request) use ($user) {
                        $data = PrierePresenter::forOwner($request);
                        $data['unreadMessagesCount'] = $request->unreadMessageCountForUser($user->id);
                        return $data;
                    })
                    ->values()
                : [],
            'receivedPrayerRequests' => $user
                ? PriereTargeting::filterVisibleForUser(
                    Priere::query()
                        ->with('requester')
                        ->where('user_id', '!=', $user->id)
                        ->get()
                        ->sortByDesc('created_at')
                        ->values(),
                    $user,
                )
                    ->map(function (Priere $request) use ($user) {
                        $data = PrierePresenter::forRecipient($request, 'membre_famille');
                        $data['unreadMessagesCount'] = $request->unreadMessageCountForUser($user->id);
                        return $data;
                    })
                    ->values()
                : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'sujet' => ['required', 'string', 'max:40'],
            'demande' => ['required', 'string', 'max:5000'],
            'mode_identite' => ['required', 'in:anonymous,visible'],
            'type_cible' => ['required', 'string'],
            'user_cible_id' => ['nullable', 'integer'],
        ]);

        $isAnonymous = $validated['mode_identite'] === 'anonymous';

        // Si mode visible, utiliser le vrai nom de l'utilisateur connecté (non modifiable)
        $visibleName = $isAnonymous ? null : trim((string) ($user->prenom ?? '') . ' ' . ($user->nom ?? ''));

        // Si mode visible et pas de nom disponible, refuser
        if (!$isAnonymous && $visibleName === '') {
            return back()->withErrors([
                'nom_affiche' => 'Votre profil ne contient pas de nom complet. Impossible d\'afficher votre nom.',
            ]);
        }

        $destinations = PriereTargeting::buildDestinationsForMember(
            $user,
            $validated['type_cible'],
            isset($validated['user_cible_id']) ? (int) $validated['user_cible_id'] : null,
        );

        DB::transaction(function () use ($user, $validated, $isAnonymous, $visibleName, $destinations) {
            $priere = Priere::create([
                'user_id' => $user->id,
                'classe_id' => $isAnonymous ? null : $user->classe_id,
                'role_soumission' => $user->role ?? 'membre_famille',
                'sujet' => trim($validated['sujet']),
                'demande' => trim($validated['demande']),
                'est_anonyme' => $isAnonymous,
                'nom_affiche' => $visibleName,
                'statut' => 'Transmise',
            ]);

            $priere->setDestinataires($destinations);
            $priere->addHistorique(
                $user,
                'creation',
                'Priere creee et transmise vers ' . collect($priere->resolveDestinataireLabels())->join(', ') . '.',
                ['type_cible' => $validated['type_cible']],
            );
            $priere->save();

            // Create PrayerMessageRead records for all destinataires (initial prayer message, comment_id = null)
            $this->createInitialPrayerNotifications($priere);
        });

        return back()->with('success', 'Votre demande de priere a ete enregistree.');
    }

    public function updateTestimony(Request $request, Priere $priere): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $validated = $request->validate([
            'temoignage' => ['required', 'string', 'max:5000'],
            'reply_to_comment_id' => ['nullable', 'integer'],
        ]);

        $isOwner = (int) $priere->user_id === (int) $user->id;

        abort_unless($isOwner || $this->canAccessReceivedPrayer($priere, $user), 403);

        if (!$isOwner) {
            $this->markPrayerAsInPrayer($priere, $user);
        }

        // Get the comment ID before adding the commentaire
        $commentaires = $priere->commentaires();
        $newCommentId = count($commentaires) + 1;

        $priere->addCommentaire(
            $user,
            trim($validated['temoignage']),
            isset($validated['reply_to_comment_id']) ? (int) $validated['reply_to_comment_id'] : null,
        );
        $priere->addHistorique(
            $user,
            'temoignage',
            $isOwner
                ? 'Un commentaire a ete ajoute par le membre.'
                : 'Un commentaire a ete ajoute par le destinataire de la priere.',
        );
        $priere->save();

        // Create notification records for other participants in the thread
        $this->createCommentNotifications($priere, $user, $commentaires, $validated['reply_to_comment_id'] ?? null);

        return back()->with('success', 'Votre commentaire a ete ajoute.');
    }

    /**
     * Create notification records for users who should be notified of a new comment
     */
    private function createCommentNotifications(Priere $priere, \App\Models\User $actor, array $oldComments, ?int $replyToCommentId = null): void
    {
        $newCommentId = count($oldComments) + 1;

        // Get all user IDs who are part of this prayer thread (author + destinataires + commenters)
        $participantIds = $this->getPrayerThreadParticipants($priere);

        // Remove the actor from the list (don't notify self)
        $participantIds = array_diff($participantIds, [$actor->id]);

        if (empty($participantIds)) {
            return;
        }

        // Create a PrayerMessageRead record for each participant (unread)
        $reads = [];
        foreach ($participantIds as $userId) {
            $reads[] = [
                'user_id' => $userId,
                'priere_id' => $priere->id,
                'comment_id' => $newCommentId, // the new comment ID
                'is_read' => false,
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (!empty($reads)) {
            \App\Models\PrayerMessageRead::insert($reads);
        }
    }

    /**
     * Create PrayerMessageRead records for all destinataires when a prayer is created
     * (initial message, not a comment, so comment_id = null)
     */
    private function createInitialPrayerNotifications(Priere $priere): void
    {
        $participantIds = $this->getPrayerThreadParticipants($priere);

        // Remove the author (they don't need notification for their own prayer)
        $participantIds = array_diff($participantIds, [$priere->user_id]);

        if (empty($participantIds)) {
            return;
        }

        $reads = [];
        foreach ($participantIds as $userId) {
            $reads[] = [
                'user_id' => $userId,
                'priere_id' => $priere->id,
                'comment_id' => null, // initial prayer message
                'is_read' => false,
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (!empty($reads)) {
            \App\Models\PrayerMessageRead::insert($reads);
        }
    }

    /**
     * Get all user IDs who are participants in this prayer thread
     * (author, destinataires, and commenters)
     */
    public function markAsRead(Request $request, Priere $priere): \Symfony\Component\HttpFoundation\Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        // Verify user can access this prayer thread
        abort_unless($this->canAccessReceivedPrayer($priere, $user), 403, 'Vous n\'etes pas autorise a acceder a cette priere.');

        // Mark all messages as read for this user in this prayer thread
        $priere->markMessagesAsReadForUser($user->id);

        return response()->json(['success' => true]);
    }

    private function getPrayerThreadParticipants(Priere $priere): array
    {
        $ids = [];

        // Add the author
        $ids[] = $priere->user_id;

        // Add destinataires
        foreach ($priere->destinataires() as $dest) {
            if (!empty($dest['user_id'])) {
                $ids[] = $dest['user_id'];
            }
        }

        // Add commenters
        foreach ($priere->commentaires() as $comment) {
            if (!empty($comment['actor_id'])) {
                $ids[] = $comment['actor_id'];
            }
        }

        return array_unique($ids);
    }

    public function updateStatus(Request $request, Priere $priere): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user && $this->canAccessReceivedPrayer($priere, $user), 403);

        $validated = $request->validate([
            'statut' => ['required', 'in:En priere'],
        ]);

        $this->markPrayerAsInPrayer($priere, $user, $validated['statut']);

        return back()->with('success', 'La demande est maintenant en priere.');
    }

    public function markFulfilled(Priere $priere): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user && $priere->user_id === $user->id, 403);

        if (count($priere->commentaires()) === 0) {
            return back()->with('error', 'Ajoutez d abord un commentaire avant de marquer cette priere comme exaucee.');
        }

        if ($priere->statut === 'Exaucement partage') {
            return back()->with('success', 'Cette priere est deja marquee comme exaucee.');
        }

        $priere->update([
            'statut' => 'Exaucement partage',
            'exaucee_le' => $priere->exaucee_le ?: now(),
        ]);

        $priere->addHistorique($user, 'exaucement', 'La priere a ete marquee comme exaucee par son auteur.');
        $priere->save();

        return back()->with('success', 'La priere a ete marquee comme exaucee.');
    }

    public function markUnfulfilled(Priere $priere): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user && $priere->user_id === $user->id, 403);

        if ($priere->statut === 'Non exaucee') {
            return back()->with('success', 'Cette priere est deja marquee comme non exaucee.');
        }

        if ($priere->statut === 'Exaucement partage') {
            return back()->with('error', 'Cette priere est deja marquee comme exaucee.');
        }

        $priere->update([
            'statut' => 'Non exaucee',
            'exaucee_le' => null,
            'exaucee_par_pasteur_id' => null,
        ]);

        $priere->addHistorique($user, 'non_exaucement', 'La priere a ete marquee comme non exaucee par son auteur.');
        $priere->save();

        return back()->with('success', 'La priere a ete marquee comme non exaucee.');
    }

    private function canAccessReceivedPrayer(Priere $priere, $user): bool
    {
        // L'auteur peut toujours accéder à sa propre prière
        if ((int) $priere->user_id === (int) $user->id) {
            return true;
        }

        // Les autres peuvent accéder si la prière leur est visible (destinataires, commentateurs, etc.)
        return PriereTargeting::filterVisibleForUser(collect([$priere]), $user)->isNotEmpty();
    }

    private function markPrayerAsInPrayer(Priere $priere, $user, string $status = 'En priere'): void
    {
        if (!in_array($priere->statut, ['Nouvelle', 'Vu', 'Transmise', 'En priere'], true)) {
            return;
        }

        if ($priere->statut !== $status) {
            $priere->update([
                'statut' => $status,
                'prise_en_priere_le' => $priere->prise_en_priere_le ?: now(),
            ]);

            $priere->addHistorique(
                $user,
                'prise_en_priere',
                'La priere a ete prise en priere par un membre de famille.',
                ['statut' => $status],
            );
            $priere->save();
        }
    }
}
