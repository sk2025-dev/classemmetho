<?php

namespace App\Http\Controllers\ResponsableFamille;

use App\Http\Controllers\Controller;
use App\Models\ClassTransferRequest;
use App\Models\Classe;
use App\Models\Family;
use App\Models\User;
use App\Services\TransferWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TransferController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $transferService = app(TransferWorkflowService::class);

        $withRelations = [
            'user.family',
            'user.classe',
            'family.responsable',
            'family.classe',
            'sourceClass',
            'targetClass',
            'targetFamily.responsable',
            'targetFamily.classe',
            'validatedBySource',
            'validatedByAccueil',
            'createdBy',
        ];

        $transfers = ClassTransferRequest::with($withRelations)
            ->where('famille_id', $user->family_id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function (ClassTransferRequest $transfer) {
                return $this->transformTransferForResponsable($transfer);
            });

        $members = User::where('family_id', $user->family_id)
            ->where('id', '!=', $user->id)
            ->where('is_family_responsible', false)
            ->with(['family:id,nom,code_famille'])
            ->get(['id', 'nom', 'prenom', 'email', 'classe_id', 'family_id', 'is_family_responsible', 'code_membre', 'date_naissance'])
            ->map(function ($user) {
                return [
                    'id' => $user->id,
                    'nom' => $user->nom,
                    'prenom' => $user->prenom,
                    'email' => $user->email,
                    'classe_id' => $user->classe_id,
                    'family_id' => $user->family_id,
                    'is_family_responsible' => $user->is_family_responsible,
                    'code_membre' => $user->code_membre ?? '',
                    'date_naissance' => $user->date_naissance,
                    'family_name' => $user->family?->nom ?? 'Sans famille',
                    'family_code' => $user->family?->code_famille ?? '',
                    'transfer_locked' => false,
                    'transfer_label' => null,
                ];
            });

        $family = $transferService
            ->hydrateFamiliesTransferState([Family::findOrFail($user->family_id)])
            ->first();

        $classes = Classe::where('id', '!=', $family->classe_id)->get(['id', 'nom']);

        // Familles pour rattachement (exclure la famille actuelle)
        $families = Family::where('id', '!=', $family->id)
            ->with(['responsable:id,nom,prenom'])
            ->get(['id', 'nom', 'code_famille', 'responsable_id'])
            ->map(fn ($f) => [
                'id' => $f->id,
                'nom' => $f->nom,
                'code_famille' => $f->code_famille,
                'responsable' => $f->responsable
                    ? trim($f->responsable->prenom . ' ' . $f->responsable->nom)
                    : null,
            ]);

        return Inertia::render('ResponsableFamille/TableauBordTransferts', [
            'transfers' => $transfers,
            'classes' => $classes,
            'families' => $families,
            'members' => $members,
            'family' => $family,
            'auth' => [
                'user' => $user,
            ],
        ]);
    }

    private function transformTransferForResponsable(ClassTransferRequest $transfer): array
    {
        $typeLabel = $this->getTypeLabel($transfer->type, $transfer->transfer_mode);
        $isEmancipation = $transfer->type === 'member_emancipation';
        $isAttach = $transfer->type === 'member_attach';
        $isInternalMember = $transfer->type === 'member';
        $isInternalFamily = $transfer->type === 'family';

        // Bénéficiaire (membre)
        $memberData = null;
        if (($isInternalMember || $isEmancipation || $isAttach) && $transfer->user) {
            $member = $transfer->user;
            $age = null;
            if ($member->date_naissance) {
                try {
                    $age = Carbon::parse($member->date_naissance)->age;
                } catch (\Exception $e) {
                    $age = null;
                }
            }
            $memberData = [
                'id' => $member->id,
                'name' => trim($member->prenom . ' ' . $member->nom),
                'nom' => $member->nom,
                'prenom' => $member->prenom,
                'email' => $member->email,
                'telephone' => $member->telephone,
                'code_membre' => $member->code_membre,
                'date_naissance' => $member->date_naissance?->format('Y-m-d'),
                'age' => $age,
                'is_adulte' => $age !== null && $age >= 18,
                'role_in_family' => $member->is_family_responsible ? 'responsable' : 'membre',
                'classe_id' => $member->classe_id,
                'classe_nom' => $member->classe?->nom,
                'family_id' => $member->family_id,
                'family_nom' => $member->family?->nom,
                'family_code' => $member->family?->code_famille,
            ];
        }

        // Famille source
        $sourceFamily = $transfer->family;
        if (!$sourceFamily && $transfer->user) {
            $sourceFamily = $transfer->user->family;
        }
        $sourceFamilyData = $sourceFamily ? [
            'id' => $sourceFamily->id,
            'nom' => $sourceFamily->nom,
            'code_famille' => $sourceFamily->code_famille,
            'responsable' => $sourceFamily->responsable ? [
                'id' => $sourceFamily->responsable->id,
                'nom' => trim($sourceFamily->responsable->prenom . ' ' . $sourceFamily->responsable->nom),
            ] : null,
            'membres_count' => $sourceFamily->users_count ?? $sourceFamily->users()->count(),
            'classe_id' => $sourceFamily->classe_id,
            'classe_nom' => $sourceFamily->classe?->nom,
        ] : null;

        // Famille cible (pour rattachement)
        $targetFamilyData = $transfer->targetFamily ? [
            'id' => $transfer->targetFamily->id,
            'nom' => $transfer->targetFamily->nom,
            'code_famille' => $transfer->targetFamily->code_famille,
            'responsable' => $transfer->targetFamily->responsable ? [
                'id' => $transfer->targetFamily->responsable->id,
                'nom' => trim($transfer->targetFamily->responsable->prenom . ' ' . $transfer->targetFamily->responsable->nom),
            ] : null,
            'classe_id' => $transfer->targetFamily->classe_id,
            'classe_nom' => $transfer->targetFamily->classe?->nom,
        ] : null;

        // Classes - fallback: sourceClass > sourceFamily.classe > user.classe
        $classeSource = $transfer->sourceClass ?? $sourceFamily?->classe ?? $transfer->user?->classe;
        $classeSourceData = $classeSource ? [
            'id' => $classeSource->id,
            'nom' => $classeSource->nom,
        ] : null;

        $classeCibleData = $transfer->targetClass ? [
            'id' => $transfer->targetClass->id,
            'nom' => $transfer->targetClass->nom,
        ] : null;

        // Demandeur
        $createdByData = $transfer->createdBy ? [
            'id' => $transfer->createdBy->id,
            'nom' => trim($transfer->createdBy->prenom . ' ' . $transfer->createdBy->nom),
            'role' => $transfer->createdBy->role,
        ] : null;

        // Validation source
        $validatedSourceData = $transfer->validatedBySource ? [
            'id' => $transfer->validatedBySource->id,
            'nom' => trim($transfer->validatedBySource->prenom . ' ' . $transfer->validatedBySource->nom),
            'role' => $transfer->validatedBySource->role,
            'date' => $transfer->validated_by_source_at?->format('Y-m-d H:i'),
        ] : null;

        // Validation accueil
        $validatedAccueilData = $transfer->validatedByAccueil ? [
            'id' => $transfer->validatedByAccueil->id,
            'nom' => trim($transfer->validatedByAccueil->prenom . ' ' . $transfer->validatedByAccueil->nom),
            'role' => $transfer->validatedByAccueil->role,
            'date' => $transfer->validated_by_accueil_at?->format('Y-m-d H:i'),
        ] : null;

        // Motif structuré (pour rattachement)
        $motifType = $transfer->motif_type ?? null;
        $autreMotif = $transfer->autre_motif ?? null;

        return [
            'id' => $transfer->id,
            'reference' => $transfer->reference,
            'status' => $transfer->status,
            'type' => $transfer->type,
            'type_label' => $typeLabel,
            'transfer_mode' => $transfer->transfer_mode ?? ($transfer->target_class_id ? 'internal' : 'external'),
            'reason' => $transfer->reason,
            'motif_type' => $motifType,
            'autre_motif' => $autreMotif,
            'refusal_reason' => $transfer->refusal_reason ?? $transfer->motif_refus ?? null,
            'new_family_name' => $transfer->type === 'member_emancipation' && $transfer->user
                ? 'Famille ' . strtoupper($transfer->user->nom)
                : null,
            'member' => $memberData,
            'family' => $transfer->family ? [
                'id' => $transfer->family->id,
                'nom' => $transfer->family->nom,
                'code_famille' => $transfer->family->code_famille,
            ] : null,
            'classe_source' => $classeSourceData,
            'classe_cible' => $classeCibleData,
            'famille_cible' => $targetFamilyData,
            'destination_city' => $transfer->destination_city,
            'destination_church' => $transfer->destination_church,
            'external_destination' => $this->formatExternalDestination($transfer),
            'created_at' => $transfer->created_at?->format('Y-m-d H:i'),
            'created_by' => $createdByData,
            'validated_source' => $validatedSourceData,
            'validated_accueil' => $validatedAccueilData,
            'famille_source' => $sourceFamilyData,
            'is_external' => $this->isExternalTransfer($transfer),
        ];
    }

    private function getTypeLabel(string $type, ?string $transferMode): string
    {
        if ($transferMode === 'external') {
            return match ($type) {
                'member' => "Sortie externe d'un membre",
                'family' => "Sortie externe d'une famille",
                default => 'Sortie externe',
            };
        }

        return match ($type) {
            'member' => "Transfert d'un membre",
            'family' => "Transfert d'une famille",
            'member_emancipation' => 'Émancipation — création d\'une nouvelle famille',
            'member_attach' => 'Rattachement à une famille existante',
            default => $type,
        };
    }

    private function isExternalTransfer(ClassTransferRequest $transfer): bool
    {
        return $transfer->transfer_mode === 'external' || !$transfer->target_class_id;
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $transferService = app(TransferWorkflowService::class);
        $request->replace($this->normalizeTransferPayload($request));

        $validated = $request->validate([
            'type' => ['required', Rule::in(['member', 'family', 'member_emancipation', 'member_attach'])],
            'transfer_mode' => ['required', Rule::in(['internal', 'external'])],
            'user_id' => [
                Rule::requiredIf(fn () => in_array($request->input('type'), ['member', 'member_emancipation', 'member_attach'])),
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'target_class_id' => [
                Rule::requiredIf(fn () => $request->input('transfer_mode') === 'internal' && !in_array($request->input('type'), ['member_emancipation', 'member_attach'])),
                'nullable',
                'integer',
                'exists:classes,id',
            ],
            'target_family_id' => [
                Rule::requiredIf(fn () => $request->input('type') === 'member_attach'),
                'nullable',
                'integer',
                'exists:families,id',
            ],
            'destination_city' => [
                Rule::requiredIf(fn () => $request->input('transfer_mode') === 'external'),
                'nullable',
                'string',
                'max:255',
            ],
            'destination_church' => [
                Rule::requiredIf(fn () => $request->input('transfer_mode') === 'external'),
                'nullable',
                'string',
                'max:255',
            ],
            'reason' => 'nullable|string|max:500',
            'motif_type' => 'nullable|string|in:mariage,regroupement,autre',
            'autre_motif' => 'nullable|string|max:255',
        ]);

        if (!$user->family_id) {
            return redirect()->back()->with('error', 'Non autorise');
        }

        try {
            DB::beginTransaction();

            $family = Family::findOrFail($user->family_id);
            $member = null;

            if (in_array($validated['type'], ['member', 'member_emancipation', 'member_attach'], true)) {
                $member = User::findOrFail($validated['user_id']);

                if ((int) $member->family_id !== (int) $user->family_id) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Le membre n\'appartient pas a cette famille');
                }

                if ($member->is_family_responsible || ((int) $member->id === (int) $user->id && $user->is_family_responsible)) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Le responsable de famille ne peut pas etre transfere seul. Utilisez le transfert de famille.');
                }

                if ($transferService->isTransferLocked($member) || $transferService->hasPendingTransferForMember($member)) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Ce membre est deja un ancien membre ou a un transfert en cours.');
                }
            } else {
                if ($transferService->isTransferLocked($family) || $transferService->hasPendingTransferForFamily($family)) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Cette famille est deja un ancien dossier ou a un transfert en cours.');
                }
            }

            $sourceClassId = $member?->classe_id ?? $family->classe_id ?? $user->classe_id;
            $isExternal = $validated['transfer_mode'] === 'external';

            // Pour émancipation et rattachement : target_class_id optionnel (même classe par défaut)
            $isNewType = in_array($validated['type'], ['member_emancipation', 'member_attach'], true);
            $targetClassId = $isNewType
                ? ($validated['target_class_id'] ?? $sourceClassId)
                : $validated['target_class_id'];

            if (!$isExternal && !$isNewType && (int) $targetClassId === (int) $sourceClassId) {
                DB::rollBack();
                return redirect()->back()->with('error', 'La classe d\'accueil doit etre differente de la classe source.');
            }

            // Validation rattachement : famille cible doit exister et être différente de la source
            if ($validated['type'] === 'member_attach') {
                $targetFamily = Family::findOrFail($validated['target_family_id']);
                if ((int) $targetFamily->id === (int) $user->family_id) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'La famille cible doit être différente de la famille d\'origine.');
                }
            }

            // Pour émancipation : vérifier que le membre est majeur (18 ans)
            if ($validated['type'] === 'member_emancipation' && $member) {
                $age = $member->date_naissance ? $member->date_naissance->age : null;
                if ($age === null || $age < 18) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Le membre doit être majeur (18 ans minimum) pour s\'émanciper.');
                }
            }

            $now = now();

            // Statut initial : EN_ATTENTE_SOURCE (le conducteur validera)
            $initialStatus = 'EN_ATTENTE_SOURCE';

            $createData = [
                'family_id' => $user->family_id,
                'user_id' => $member?->id,
                'source_class_id' => $sourceClassId,
                'target_class_id' => $targetClassId,
                'target_family_id' => $validated['target_family_id'] ?? null,
                'type' => $validated['type'],
                'transfer_mode' => $validated['transfer_mode'],
                'reason' => $validated['reason'] ?? null,
                'destination_city' => $isExternal ? $validated['destination_city'] : null,
                'destination_church' => $isExternal ? $validated['destination_church'] : null,
                'status' => $initialStatus,
                'reference' => ClassTransferRequest::generateReference(),
                'created_by_id' => $user->id,
            ];

            // Ajouter motif_type et autre_motif si les colonnes existent
            if (Schema::hasColumn('demandes_transfert_classe', 'motif_type')) {
                $createData['motif_type'] = $validated['motif_type'] ?? null;
            }
            if (Schema::hasColumn('demandes_transfert_classe', 'autre_motif')) {
                $createData['autre_motif'] = $validated['autre_motif'] ?? null;
            }

            $transfer = ClassTransferRequest::create($createData);

            $transferService->lockForPendingTransfer($transfer);

            DB::commit();

            $message = $isExternal
                ? "Demande de sortie externe creee avec succes (Ref: {$transfer->reference}). En attente de confirmation du conducteur de la classe."
                : "Demande de transfert creee avec succes (Ref: {$transfer->reference}). En attente de validation du conducteur source.";

            return redirect()
                ->route('responsable_famille.transferts.index')
                ->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Erreur lors de la creation : ' . $e->getMessage());
        }
    }

    public function transfer(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:membre,famille',
            'member_id' => 'nullable|integer|exists:users,id',
            'family_id' => 'required|integer|exists:families,id',
            'target_class_id' => 'required|integer|exists:classes,id',
        ]);

        $user = Auth::user();

        if ($user->family_id != $validated['family_id']) {
            return response()->json(['message' => 'Non autorise'], 403);
        }

        try {
            DB::beginTransaction();

            $targetClass = Classe::findOrFail($validated['target_class_id']);
            $transferredCount = 0;

            if ($validated['type'] === 'membre') {
                $member = User::findOrFail($validated['member_id']);

                if ($member->family_id != $validated['family_id']) {
                    DB::rollBack();
                    return response()->json(['message' => 'Le membre n\'appartient pas a cette famille'], 403);
                }

                $member->update(['classe_id' => $targetClass->id]);
                $transferredCount = 1;
            } elseif ($validated['type'] === 'famille') {
                $transferred = User::where('family_id', $validated['family_id'])
                    ->where('id', '!=', $user->id)
                    ->update(['classe_id' => $targetClass->id]);

                $transferredCount = $transferred;
            }

            DB::commit();

            return response()->json([
                'message' => "Transfert reussi : {$transferredCount} membre(s) transferes vers {$targetClass->nom}",
                'success' => true,
                'transferred_count' => $transferredCount,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Erreur lors du transfert : ' . $e->getMessage(),
                'success' => false,
            ], 500);
        }
    }

    private function normalizeTransferPayload(Request $request): array
    {
        $payload = $request->all();
        $legacyExternal = ($payload['type'] ?? null) === 'external';

        if ($legacyExternal) {
            $payload['transfer_mode'] = 'external';
            $payload['type'] = !empty($payload['user_id']) ? 'member' : 'family';
        }

        $payload['transfer_mode'] = $payload['transfer_mode'] ?? 'internal';

        return $payload;
    }

    private function formatExternalDestination(ClassTransferRequest $transfer): ?string
    {
        $parts = array_values(array_filter([
            $transfer->destination_church,
            $transfer->destination_city,
        ]));

        return empty($parts) ? null : implode(' - ', $parts);
    }
}
