<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Presence;
use App\Models\SpecialEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PresenceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'code_membre' => ['required', 'string', 'max:30'],
        ]);

        // L'utilisateur authentifié est le marqueur de présence
        $marker = Auth::user();

        // Vérifier que l'utilisateur a la fonction "marqueur de présence"
        if (! $this->isPresenceMarker($marker)) {
            return response()->json([
                'success' => false,
                'message' => 'Accès refusé. Seuls les marqueurs de présence peuvent effectuer cette action.',
            ], 403);
        }

        $event = $this->resolveEventByToken($validated['token']);
        if (! $event) {
            return response()->json([
                'success' => false,
                'message' => 'QR code invalide.',
            ], 404);
        }

        // Vérifier que le marqueur appartient à la classe de l'événement
        if ((int) $marker->classe_id !== (int) $event->class_id) {
            return response()->json([
                'success' => false,
                'message' => 'Ce QR code ne correspond pas à votre classe.',
            ], 403);
        }

        if ($windowError = $this->checkQrWindowOpen($event)) {
            return $windowError;
        }

        // Trouver le membre à pointer par son code_membre dans la même classe
        $member = User::query()
            ->where('code_membre', $validated['code_membre'])
            ->where('classe_id', $event->class_id)
            ->first();

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'Code membre invalide ou membre n\'appartenant pas à votre classe.',
            ], 422);
        }

        return $this->checkInMember($event, $member, 'qr_code');
    }

    /**
     * Pointage de sa propre présence, depuis l'espace membre connecté, en scannant
     * avec la caméra intégrée le QR code affiché pour l'activité (pas besoin de
     * ressaisir son code membre : l'utilisateur authentifié est le membre pointé).
     */
    public function scanSelf(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'qr_content' => ['required', 'string', 'max:500'],
        ]);

        $token = $this->extractTokenFromQrContent($validated['qr_content']);
        $event = $this->resolveEventByToken($token);
        if (! $event) {
            return response()->json([
                'success' => false,
                'message' => 'QR code invalide.',
            ], 404);
        }

        if ($windowError = $this->checkQrWindowOpen($event)) {
            return $windowError;
        }

        $member = Auth::user();
        if ((int) $member->classe_id !== (int) $event->class_id) {
            return response()->json([
                'success' => false,
                'message' => "Ce QR code ne correspond pas à votre classe.",
            ], 403);
        }

        return $this->checkInMember($event, $member, 'qr_self_scan');
    }

    private function resolveEventByToken(string $token): ?SpecialEvent
    {
        return SpecialEvent::query()
            ->where('qr_token', $token)
            ->where('is_parish', false)
            ->first();
    }

    /**
     * Le QR affiché encode l'URL complète (.../presence/{token}) ; on isole le
     * dernier segment du chemin pour retrouver le token. Si le contenu scanné
     * n'est pas une URL (token brut), on le retourne tel quel.
     */
    private function extractTokenFromQrContent(string $content): string
    {
        $content = trim($content);
        $path = parse_url($content, PHP_URL_PATH);

        if ($path) {
            $segments = array_values(array_filter(explode('/', $path)));
            if (! empty($segments)) {
                return (string) end($segments);
            }
        }

        return $content;
    }

    private function checkQrWindowOpen(SpecialEvent $event): ?JsonResponse
    {
        if ($event->qr_expires_at && now()->greaterThan($event->qr_expires_at)) {
            return response()->json([
                'success' => false,
                'message' => 'Ce QR code a expiré.',
            ], 410);
        }

        $programmeStartAt = $this->resolveProgrammeStartAt($event);
        if (now()->lt($programmeStartAt)) {
            $remainingMinutes = now()->diffInMinutes($programmeStartAt);
            $remainingLabel = $remainingMinutes >= 60
                ? sprintf('%dh%02d', intdiv($remainingMinutes, 60), $remainingMinutes % 60)
                : sprintf('%d min', $remainingMinutes);

            return response()->json([
                'success' => false,
                'message' => "L'activité n'a pas encore commencé. Vous pourrez scanner dans {$remainingLabel}.",
            ], 423);
        }

        return null;
    }

    private function checkInMember(SpecialEvent $event, User $member, string $methode): JsonResponse
    {
        $alreadyAbsent = Presence::query()
            ->where('special_event_id', $event->id)
            ->where('membre_famille_id', $member->id)
            ->where('statut', 'absent')
            ->exists();

        if ($alreadyAbsent) {
            return response()->json([
                'success' => false,
                'message' => 'Vous êtes déjà marqué absent pour cette activité. Pointage non autorisé.',
            ], 409);
        }

        $programmeEndAt = $this->resolveProgrammeEndAt($event);
        if (now()->greaterThanOrEqualTo($programmeEndAt)) {
            return response()->json([
                'success' => false,
                'message' => "Cette activité est terminée. Le scan n'est plus possible.",
            ], 410);
        }

        $alreadyExists = Presence::query()
            ->where('special_event_id', $event->id)
            ->where('membre_famille_id', $member->id)
            ->where('statut', 'present')
            ->exists();

        if ($alreadyExists) {
            return response()->json([
                'success' => false,
                'message' => 'Présence déjà enregistrée.',
            ], 409);
        }

        Presence::create([
            'activite_id' => null,
            'special_event_id' => $event->id,
            'membre_famille_id' => $member->id,
            'statut' => 'present',
            'marquee_par' => Auth::id(),
            'marquee_le' => now(),
            'methode' => $methode,
            'notes' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Présence enregistrée avec succès.',
            'data' => [
                'event' => [
                    'id' => $event->id,
                    'title' => $event->title,
                    'date' => $event->date,
                ],
                'member' => [
                    'id' => $member->id,
                    'nom' => $member->nom,
                    'prenom' => $member->prenom,
                    'code_membre' => $member->code_membre,
                ],
            ],
        ]);
    }

    public function programmeSummary(Request $request, SpecialEvent $event): JsonResponse
    {
        $user = Auth::user();
        $isConducteur = $user && $user->hasConducteurAccess();
        $isPresenceMarker = $user && $this->isPresenceMarker($user);

        if (! $user || (int) $user->classe_id !== (int) $event->class_id || (! $isConducteur && ! $isPresenceMarker)) {
            return response()->json([
                'success' => false,
                'message' => 'Accès refusé.',
            ], 403);
        }

        $members = User::query()
            ->where('classe_id', $event->class_id)
            ->with('family:id,nom')
            ->get(['id', 'nom', 'prenom', 'code_membre', 'family_id']);

        $presenceRows = Presence::query()
            ->where('special_event_id', $event->id)
            ->where('statut', 'present')
            ->with('membre:id,nom,prenom,code_membre,family_id', 'membre.family:id,nom')
            ->get();

        $presentIds = $presenceRows->pluck('membre_famille_id')->unique();

        $presents = $presenceRows->map(function (Presence $presence) {
            return [
                'id' => $presence->membre?->id,
                'nom' => $presence->membre?->nom,
                'prenom' => $presence->membre?->prenom,
                'code_membre' => $presence->membre?->code_membre,
                'famille' => $presence->membre?->family ? ['nom' => $presence->membre->family->nom] : null,
                'statut' => $presence->statut,
                'marquee_le' => $presence->marquee_le,
                'methode' => $presence->methode,
            ];
        })->values();

        $nonScannes = $members
            ->whereNotIn('id', $presentIds)
            ->map(function (User $member) {
                return [
                    'id' => $member->id,
                    'nom' => $member->nom,
                    'prenom' => $member->prenom,
                    'code_membre' => $member->code_membre,
                    'famille' => $member->family ? ['nom' => $member->family->nom] : null,
                ];
            })
            ->values();

        $programmeStartAt = $this->resolveProgrammeStartAt($event);
        $programmeEndAt = $this->resolveProgrammeEndAt($event);
        $graceEndAt = $programmeEndAt->copy()->addHours(2);

        $isClosed = now()->greaterThanOrEqualTo($programmeEndAt);
        if ($isClosed) {
            $this->persistAbsencesAtClosure($event, $members, $presentIds);
        }

        $absenceIds = Presence::query()
            ->where('special_event_id', $event->id)
            ->where('statut', 'absent')
            ->pluck('membre_famille_id');

        $absents = $isClosed ? $nonScannes : collect();
        $pending = $isClosed ? collect() : $nonScannes;

        $membres = $members->map(function (User $member) use ($presentIds, $absenceIds, $isClosed) {
            if ($presentIds->contains($member->id)) {
                $statut = 'present';
            } elseif ($absenceIds->contains($member->id)) {
                $statut = 'absent';
            } elseif ($isClosed) {
                $statut = 'absent';
            } else {
                $statut = null;
            }

            return [
                'id' => $member->id,
                'nom' => $member->nom,
                'prenom' => $member->prenom,
                'code_membre' => $member->code_membre,
                'statut' => $statut,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'programme' => [
                'id' => $event->id,
                'title' => $event->title,
                'date' => $event->date,
                'time' => $event->time,
                'end_time' => $event->end_time,
                'is_closed' => $isClosed,
                'start_at' => $programmeStartAt->toDateTimeString(),
                'end_at' => $programmeEndAt->toDateTimeString(),
                'grace_end_at' => $graceEndAt->toDateTimeString(),
            ],
            'stats' => [
                'total_membres' => $members->count(),
                'presents' => $presents->count(),
                'absents' => $absents->count(),
                'non_scannes' => $pending->count(),
            ],
            'membres' => $membres,
            'presents' => $presents,
            'absents' => $absents->values(),
            'non_scannes' => $pending->values(),
            'mode' => 'qr_read_only',
        ]);
    }

    public function marquerPresenceManuelle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => ['required', 'integer', 'exists:special_events,id'],
            'member_id' => ['nullable', 'integer', 'exists:users,id'],
            'code_membre' => ['nullable', 'string', 'max:30'],
        ]);

        if (empty($validated['member_id']) && empty($validated['code_membre'])) {
            return response()->json([
                'success' => false,
                'message' => 'Membre ou code manquant.',
            ], 422);
        }

        $user = Auth::user();
        if (! $user || ! $this->isPresenceMarker($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Accès refusé.',
            ], 403);
        }

        $event = SpecialEvent::query()
            ->whereKey($validated['event_id'])
            ->where('class_id', $user->classe_id)
            ->where('is_parish', false)
            ->first();

        if (! $event) {
            return response()->json([
                'success' => false,
                'message' => 'Activité introuvable ou non autorisée.',
            ], 404);
        }

        $programmeStartAt = $this->resolveProgrammeStartAt($event);
        if (now()->lt($programmeStartAt)) {
            return response()->json([
                'success' => false,
                'message' => "L'activité n'a pas encore commencé. Le marquage sera disponible à partir du " . $programmeStartAt->format('d/m/Y à H\hi') . '.',
            ], 423);
        }

        $programmeEndAt = $this->resolveProgrammeEndAt($event);
        $graceEndAt = $programmeEndAt->copy()->addHours(2);
        if (now()->greaterThan($graceEndAt)) {
            return response()->json([
                'success' => false,
                'message' => "Le délai de marquage est expiré. Vous aviez jusqu'au " . $graceEndAt->format('d/m/Y à H\hi') . ' pour marquer les présences.',
            ], 410);
        }

        $memberQuery = User::query()->where('classe_id', $event->class_id);
        if (!empty($validated['member_id'])) {
            $memberQuery->whereKey($validated['member_id']);
        } else {
            $memberQuery->where('code_membre', $validated['code_membre']);
        }
        $member = $memberQuery->first();

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'Membre introuvable ou non autorisé.',
            ], 422);
        }

        $presence = Presence::query()
            ->where('special_event_id', $event->id)
            ->where('membre_famille_id', $member->id)
            ->first();

        if ($presence && $presence->statut === 'present') {
            return response()->json([
                'success' => false,
                'message' => 'Présence déjà enregistrée.',
            ], 409);
        }

        $payload = [
            'activite_id' => null,
            'special_event_id' => $event->id,
            'membre_famille_id' => $member->id,
            'statut' => 'present',
            'marquee_par' => Auth::id(),
            'marquee_le' => now(),
            'methode' => !empty($validated['code_membre']) ? 'qr_carte_membre' : 'marquage_manuel',
            'notes' => !empty($validated['code_membre'])
                ? 'Présence marquée via scan de la carte virtuelle'
                : 'Présence marquée manuellement par le marqueur de présence',
        ];

        if ($presence) {
            $presence->update($payload);
        } else {
            Presence::create($payload);
        }

        return response()->json([
            'success' => true,
            'message' => 'Présence marquée manuellement.',
            'data' => [
                'event' => [
                    'id' => $event->id,
                    'title' => $event->title,
                    'date' => $event->date,
                ],
                'member' => [
                    'id' => $member->id,
                    'nom' => $member->nom,
                    'prenom' => $member->prenom,
                    'code_membre' => $member->code_membre,
                ],
            ],
        ]);
    }

    /**
     * Permet au conducteur de corriger a posteriori le statut de présence d'un membre
     * (présent / absent / excusé), sans les restrictions horaires du pointage normal.
     * Route : POST /conducteur/presences/corriger
     */
    public function corrigerPresence(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => ['required', 'integer', 'exists:special_events,id'],
            'member_id' => ['required', 'integer', 'exists:users,id'],
            'statut' => ['required', 'string', 'in:present,absent,excuse'],
            'motif' => ['nullable', 'string', 'max:255'],
        ]);

        $user = Auth::user();
        if (! $user || !$user->hasConducteurAccess()) {
            return response()->json([
                'success' => false,
                'message' => 'Seul le conducteur peut corriger une présence.',
            ], 403);
        }

        if (! $user->classe_id) {
            return response()->json([
                'success' => false,
                'message' => 'Conducteur sans classe associee.',
            ], 422);
        }

        $event = SpecialEvent::query()
            ->whereKey($validated['event_id'])
            ->where('class_id', $user->classe_id)
            ->where('is_parish', false)
            ->first();

        if (! $event) {
            return response()->json([
                'success' => false,
                'message' => 'Activité introuvable ou non autorisée.',
            ], 404);
        }

        $member = User::query()
            ->whereKey($validated['member_id'])
            ->where('classe_id', $event->class_id)
            ->first();

        if (! $member) {
            return response()->json([
                'success' => false,
                'message' => 'Membre introuvable ou non autorisé.',
            ], 422);
        }

        $notes = 'Présence corrigée manuellement par le conducteur';
        if (!empty($validated['motif'])) {
            $notes .= ' : ' . $validated['motif'];
        }

        $payload = [
            'activite_id' => null,
            'special_event_id' => $event->id,
            'membre_famille_id' => $member->id,
            'statut' => $validated['statut'],
            'marquee_par' => Auth::id(),
            'marquee_le' => now(),
            'methode' => 'correction_conducteur',
            'notes' => $notes,
        ];

        $presence = Presence::query()
            ->where('special_event_id', $event->id)
            ->where('membre_famille_id', $member->id)
            ->first();

        if ($presence) {
            $presence->update($payload);
        } else {
            Presence::create($payload);
        }

        return response()->json([
            'success' => true,
            'message' => 'Présence corrigée avec succès.',
            'data' => [
                'event_id' => $event->id,
                'member_id' => $member->id,
                'statut' => $validated['statut'],
            ],
        ]);
    }

    private function isPresenceMarker(User $user): bool
    {
        $user->loadMissing('fonction');
        $nom = mb_strtolower(trim((string) ($user->fonction?->nom ?? '')));
        $nom = strtr($nom, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'à' => 'a', 'â' => 'a', 'ù' => 'u', 'û' => 'u',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ç' => 'c',
        ]);

        return in_array($nom, ['marqueur de presence', 'marqueur presence'], true);
    }

    private function resolveProgrammeStartAt(SpecialEvent $event): Carbon
    {
        $startAt = Carbon::parse($event->date);

        if (! empty($event->time)) {
            $t = Carbon::parse($event->time);
            $startAt->setTime($t->hour, $t->minute, $t->second);
        } else {
            $startAt->setTime(0, 0, 0);
        }

        return $startAt;
    }

    private function resolveProgrammeEndAt(SpecialEvent $event): Carbon
    {
        $programmeEndAt = Carbon::parse($event->date);

        if (! empty($event->end_time)) {
            $endTime = Carbon::parse($event->end_time);
            $programmeEndAt->setTime($endTime->hour, $endTime->minute, $endTime->second);
        } elseif (! empty($event->time)) {
            $startTime = Carbon::parse($event->time);
            $programmeEndAt->setTime($startTime->hour, $startTime->minute, $startTime->second);
        } else {
            $programmeEndAt->setTime(23, 59, 59);
        }

        return $programmeEndAt;
    }

    private function persistAbsencesAtClosure(SpecialEvent $event, $members, $presentIds): void
    {
        $existingMemberIds = Presence::query()
            ->where('special_event_id', $event->id)
            ->pluck('membre_famille_id');

        $toInsert = $members
            ->filter(function (User $member) use ($presentIds, $existingMemberIds) {
                return ! $presentIds->contains($member->id) && ! $existingMemberIds->contains($member->id);
            })
            ->map(function (User $member) use ($event) {
                return [
                    'activite_id' => null,
                    'special_event_id' => $event->id,
                    'membre_famille_id' => $member->id,
                    'statut' => 'absent',
                    'marquee_par' => null,
                    'marquee_le' => now(),
                    'methode' => 'auto_cloture',
                    'notes' => 'Absence automatique (non scanné avant fin de l\'activité)',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            })
            ->values()
            ->all();

        if (! empty($toInsert)) {
            Presence::insert($toInsert);
        }
    }
}
