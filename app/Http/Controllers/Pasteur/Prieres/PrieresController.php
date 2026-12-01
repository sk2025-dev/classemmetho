<?php

namespace App\Http\Controllers\Pasteur\Prieres;

use App\Http\Controllers\Controller;
use App\Models\Priere;
use App\Models\PrayerMessageRead;
use App\Support\PrierePresenter;
use App\Support\PriereTargeting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PrieresController extends Controller
{
    private const AVAILABLE_REACTIONS = ['🙏', '❤️', '🙌', '😊', '🔥'];

    public function index(): Response
    {
        $user = Auth::user();

        return Inertia::render('Pasteur/Prieres/Index', [
            'authUser' => [
                'id' => $user?->id,
                'nom' => $user?->nom,
                'prenom' => $user?->prenom,
            ],
            'prayerRequests' => PriereTargeting::filterVisibleForUser(
                Priere::query()->with('requester')->latest()->get(),
                $user,
            )
                ->map(function (Priere $request) use ($user) {
                    $data = PrierePresenter::forRecipient($request, 'pasteur', $user?->id);
                    $data['unreadMessagesCount'] = $request->unreadMessageCountForUser($user->id);
                    return $data;
                })
                ->values(),
        ]);
    }

    public function updateStatus(Request $request, Priere $priere): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user, 403);
        abort_unless($this->canAccessPrayer($priere, $user), 403);

        $validated = $request->validate([
            'statut' => ['required', 'in:Vu,En priere'],
        ]);

        $status = $validated['statut'];
        $updates = ['statut' => $status];

        if ($status === 'Vu') {
            $updates['vue_le'] = now();
            $updates['vue_par_pasteur_id'] = $user->id;
        } elseif ($status === 'En priere') {
            $updates['vue_le'] = $priere->vue_le ?: now();
            $updates['vue_par_pasteur_id'] = $priere->vue_par_pasteur_id ?: $user->id;
            $updates['prise_en_priere_le'] = now();
            $updates['prise_en_priere_par_pasteur_id'] = $user->id;
        }

        $priere->update($updates);

        $priere->addHistorique($user, 'statut', 'Le statut de la priere a ete mis a jour vers ' . $status . '.', ['statut' => $status]);
        $priere->save();

        return back()->with('success', 'Le statut de la demande a ete mis a jour.');
    }

    public function addComment(Request $request, Priere $priere): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user, 403);
        abort_unless($this->canAccessPrayer($priere, $user), 403);

        if (in_array($priere->statut, ['Exaucement', 'Exaucement partage'], true)) {
            return back()->with('error', 'Les commentaires sont fermes une fois la priere exaucee.');
        }

        $validated = $request->validate([
            'commentaire' => ['required', 'string', 'max:5000'],
            'reply_to_comment_id' => ['nullable', 'integer'],
        ]);

        $oldComments = $priere->commentaires();

        $priere->addCommentaire(
            $user,
            trim($validated['commentaire']),
            isset($validated['reply_to_comment_id']) ? (int) $validated['reply_to_comment_id'] : null,
        );
        $priere->addHistorique($user, 'commentaire_pasteur', 'Un commentaire a ete ajoute par le pasteur.');
        $priere->save();

        // Create notification records for other participants in the thread
        $this->createCommentNotifications($priere, $user, $oldComments, $validated['reply_to_comment_id'] ?? null);

        return back()->with('success', 'Le commentaire du pasteur a ete ajoute.');
    }

    public function toggleReaction(Request $request, Priere $priere): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user, 403);
        abort_unless($this->canAccessPrayer($priere, $user), 403);

        $validated = $request->validate([
            'comment_id' => ['required', 'integer'],
            'emoji' => ['required', 'string', 'in:' . implode(',', Priere::AVAILABLE_REACTIONS)],
        ]);

        if (in_array($priere->statut, ['Exaucement', 'Exaucement partage'], true)) {
            return back()->with('error', 'Les reactions sont fermees une fois la priere exaucee.');
        }

        $commentId = (int) $validated['comment_id'];
        $emoji = $validated['emoji'];
        $commentExists = collect($priere->commentaires())
            ->contains(fn (array $comment) => (int) ($comment['id'] ?? 0) === $commentId);

        if (!$commentExists) {
            return back()->with('error', 'Le commentaire cible est introuvable.');
        }

        if (!$priere->addReactionToComment($commentId, (int) $user->id, $emoji)) {
            return back()->with('error', 'Vous avez deja reagit a ce commentaire.');
        }

        $priere->save();

        return back();
    }

    private function canAccessPrayer(Priere $priere, $user): bool
    {
        return PriereTargeting::filterVisibleForUser(collect([$priere]), $user)->isNotEmpty();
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
                'comment_id' => $newCommentId,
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
}
