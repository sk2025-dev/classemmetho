<?php

namespace App\Http\Controllers\Conducteur;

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

class TransferWorkflowController extends Controller
{
    private const COMPLETED_STATUS = 'TERMINEE';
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

        $pendingTransfers = ClassTransferRequest::with($withRelations)
            ->where(function ($query) use ($user) {
                $query->where(function ($q) use ($user) {
                    $q->where('classe_source_id', $user->classe_id)
                        ->where('statut', 'EN_ATTENTE_SOURCE');
                })
                    ->orWhere(function ($q) use ($user) {
                        $q->where('classe_cible_id', $user->classe_id)
                            ->where('statut', 'EN_ATTENTE_ACCUEIL');
                    })
                    ->orWhere(function ($q) use ($user) {
                        $q->where('validateur_source_id', $user->id)
                            ->where('statut', 'EN_ATTENTE_ACCUEIL');
                    });
            })
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn (ClassTransferRequest $transfer) => $this->transformTransfer($transfer, $user));

        $processedTransfers = ClassTransferRequest::with($withRelations)
            ->whereIn('statut', ['TERMINEE', 'REFUSEE', 'EN_ATTENTE_PASTEUR'])
            ->where(function ($query) use ($user) {
                $query->where('validateur_source_id', $user->id)
                    ->orWhere('validateur_accueil_id', $user->id)
                    ->orWhere('createur_id', $user->id);
            })
            ->orderBy('updated_at', 'desc')
            ->limit(50)
            ->get()
            ->map(fn (ClassTransferRequest $transfer) => $this->transformTransfer($transfer, $user));

        $classes = Classe::query()
            ->where('id', '!=', $user->classe_id)
            ->orderBy('nom')
            ->get(['id', 'nom']);

        $families = Family::query()
            ->with(['responsable:id,nom,prenom'])
            ->withCount('users')
            ->where('classe_id', $user->classe_id)
            ->orderBy('nom')
            ->get();

        $families = $transferService
            ->hydrateFamiliesTransferState($families)
            ->values()
            ->map(function (Family $family) {
                return [
                    'id' => $family->id,
                    'nom' => $family->nom,
                    'code_famille' => $family->code_famille,
                    'transfer_status' => $family->transfer_status,
                    'transfer_label' => $family->transfer_label,
                    'transfer_locked' => (bool) $family->transfer_locked,
                    'responsable' => $family->responsable
                        ? trim($family->responsable->nom . ' ' . $family->responsable->prenom)
                        : null,
                    'members_count' => $family->users_count,
                ];
            });

        $members = User::query()
            ->with(['family:id,nom,code_famille'])
            ->where('classe_id', $user->classe_id)
            ->where('role', '!=', 'conducteur')
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get([
                'id',
                'classe_id',
                'nom',
                'prenom',
                'email',
                'telephone',
                'code_membre',
                'family_id',
                'is_family_responsible',
            ]);

        $members = $transferService
            ->hydrateUsersTransferState($members)
            ->values()
            ->map(function (User $member) {
                return [
                    'id' => $member->id,
                    'classe_id' => $member->classe_id,
                    'nom' => $member->nom,
                    'prenom' => $member->prenom,
                    'email' => $member->email,
                    'telephone' => $member->telephone,
                    'code_membre' => $member->code_membre,
                    'family_id' => $member->family_id,
                    'family_name' => $member->family?->nom,
                    'family_code' => $member->family?->code_famille,
                    'transfer_status' => $member->transfer_status,
                    'transfer_label' => $member->transfer_label,
                    'transfer_locked' => (bool) $member->transfer_locked,
                ];
            });

        return Inertia::render('Conducteur/TransfersWorkflow', [
            'pendingTransfers' => $pendingTransfers,
            'processedTransfers' => $processedTransfers,
            'classes' => $classes,
            'families' => $families,
            'members' => $members,
            'stats' => [
                'total' => $pendingTransfers->count() + $processedTransfers->count(),
                'pending_source' => $pendingTransfers->where('approval_stage', 'source')->count(),
                'pending_accueil' => $pendingTransfers->where('approval_stage', 'accueil')->count(),
                'pending_other_class' => $pendingTransfers->where('waiting_on_other_class', true)->count(),
                'completed' => $processedTransfers->where('status', 'TERMINEE')->count(),
                'refused' => $processedTransfers->where('status', 'REFUSEE')->count(),
            ],
            'userClass' => [
                'id' => $user->classe_id,
                'nom' => $user->classe?->nom ?? 'Classe inconnue',
            ],
            'auth' => [
                'user' => $user,
            ],
        ]);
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
            'family_id' => [
                Rule::requiredIf(fn () => $request->input('type') === 'family'),
                'nullable',
                'integer',
                'exists:families,id',
            ],
            'target_class_id' => [
                Rule::requiredIf(fn () => $request->input('transfer_mode') === 'internal' && $request->input('type') !== 'member_emancipation' && $request->input('type') !== 'member_attach'),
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

        if (!$user->classe_id) {
            return redirect()->back()->with('error', 'Classe conducteur introuvable.');
        }

        try {
            DB::beginTransaction();

            $member = null;
            $family = null;

            if (in_array($validated['type'], ['member', 'member_emancipation', 'member_attach'], true)) {
                $member = User::query()
                    ->with('family')
                    ->findOrFail($validated['user_id']);

                if ((int) $member->classe_id !== (int) $user->classe_id) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Ce membre n\'appartient pas a votre classe.');
                }

                if (!$member->family_id || !$member->family) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Le membre selectionne n\'est rattache a aucune famille.');
                }

                if ($member->is_family_responsible) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Le responsable de famille ne peut pas etre transfere seul. Utilisez un transfert de famille.');
                }

                if (in_array($member->role, ['admin', 'pasteur', 'conducteur', 'bureau_conducteur'], true)) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Ce profil ne peut pas etre transfere depuis cet ecran.');
                }

                if ($transferService->isTransferLocked($member) || $transferService->hasPendingTransferForMember($member)) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Ce membre est deja un ancien membre ou a un transfert en cours.');
                }

                $family = $member->family;
            } else {
                $family = Family::query()->findOrFail($validated['family_id']);

                if ((int) $family->classe_id !== (int) $user->classe_id) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Cette famille n\'appartient pas a votre classe.');
                }

                if ($transferService->isTransferLocked($family) || $transferService->hasPendingTransferForFamily($family)) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Cette famille est deja un ancien dossier ou a un transfert en cours.');
                }
            }

            $sourceClassId = $member?->classe_id ?? $family?->classe_id ?? $user->classe_id;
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
                if ((int) $targetFamily->id === (int) ($family?->id ?? $member?->family_id)) {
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

            // Détermine le statut initial selon l'initiateur (conducteur = validation source auto)
            $initialStatus = $isExternal ? 'EN_ATTENTE_PASTEUR' : $transferService->determineNextStatusAfterSourceValidation(
                (object) [
                    'type' => $validated['type'],
                    'source_class_id' => $sourceClassId,
                    'target_class_id' => $targetClassId,
                ],
                $user
            );

            $createData = [
                'family_id' => $family?->id,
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
                'validated_by_source_id' => $initialStatus === self::COMPLETED_STATUS ? $user->id : null,
                'validated_by_source_at' => $initialStatus === self::COMPLETED_STATUS ? $now : null,
            ];

            // Ajouter motif_type et autre_motif si les colonnes existent
            if (Schema::hasColumn('demandes_transfert_classe', 'motif_type')) {
                $createData['motif_type'] = $validated['motif_type'] ?? null;
            }
            if (Schema::hasColumn('demandes_transfert_classe', 'autre_motif')) {
                $createData['autre_motif'] = $validated['autre_motif'] ?? null;
            }

            $transfer = ClassTransferRequest::create($createData);

            // Si status = TERMINEE direct, exécuter le transfert
            if ($initialStatus === 'TERMINEE') {
                $transferService->completeTransfer($transfer);
            } else {
                $transferService->lockForPendingTransfer($transfer);
            }

            DB::commit();

            $message = $isExternal
                ? "Sortie externe enregistree et cloturee avec succes (Ref: {$transfer->reference})."
                : ($initialStatus === 'TERMINEE'
                    ? "Transfert effectue avec succes (Ref: {$transfer->reference})."
                    : "Demande de transfert envoyee avec succes (Ref: {$transfer->reference}). En attente du conducteur de la classe d'accueil.");

            return redirect()
                ->route('conducteur.transferts.index')
                ->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Erreur lors de la creation : ' . $e->getMessage());
        }
    }

    public function approveAsSource($id)
    {
        $transfer = ClassTransferRequest::findOrFail($id);
        $user = Auth::user();
        $transferService = app(TransferWorkflowService::class);

        if ($user->classe_id != $transfer->source_class_id) {
            return redirect()->back()->with('error', 'Non autorise');
        }

        if ($transfer->status !== 'EN_ATTENTE_SOURCE') {
            return redirect()->back()->with('error', 'Cette demande ne peut pas etre approuvee a ce stade');
        }

        if ($this->isExternalTransfer($transfer)) {
            try {
                DB::beginTransaction();

                // Le conducteur valide la source, mais c'est le pasteur qui clôture
                $transfer->update([
                    'status' => 'EN_ATTENTE_PASTEUR',
                    'validated_by_source_id' => $user->id,
                    'validated_by_source_at' => now(),
                ]);

                $transferService->lockForPendingTransfer($transfer);

                DB::commit();
                return redirect()->back()->with('success', 'Sortie externe transmise au pasteur pour validation finale.');
            } catch (\Exception $e) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Erreur : ' . $e->getMessage());
            }
        }

        // Nouveaux types + transferts standards : utiliser le service pour déterminer le statut suivant
        $nextStatus = $transferService->determineNextStatusAfterSourceValidation($transfer, $user);

        try {
            DB::beginTransaction();

            $transfer->update([
                'status' => $nextStatus,
                'validated_by_source_id' => $user->id,
                'validated_by_source_at' => now(),
            ]);

            if ($nextStatus === 'TERMINEE') {
                $transferService->completeTransfer($transfer);
            } else {
                $transferService->lockForPendingTransfer($transfer);
            }

            DB::commit();

            return redirect()->back()->with('success', $nextStatus === 'TERMINEE'
                ? 'Demande approuvée et transfert exécuté automatiquement.'
                : 'Demande approuvée. En attente de validation accueil.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Erreur : ' . $e->getMessage());
        }
    }

    public function approveAsAccueil($id)
    {
        $transfer = ClassTransferRequest::findOrFail($id);
        $user = Auth::user();
        $transferService = app(TransferWorkflowService::class);

        if ($user->classe_id != $transfer->target_class_id) {
            return redirect()->back()->with('error', 'Non autorise');
        }

        if ($transfer->status !== 'EN_ATTENTE_ACCUEIL') {
            return redirect()->back()->with('error', 'Cette demande ne peut pas etre approuvee a ce stade');
        }

        try {
            DB::beginTransaction();

            $transfer->update([
                'status' => 'TERMINEE',
                'validated_by_accueil_id' => $user->id,
                'validated_by_accueil_at' => now(),
            ]);

            $transferService->completeTransfer($transfer);

            DB::commit();

            return redirect()->back()->with('success', 'Demande approuvee et transfert complete.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Erreur : ' . $e->getMessage());
        }
    }

    public function refuse(Request $request, $id)
    {
        $transfer = ClassTransferRequest::findOrFail($id);
        $user = Auth::user();
        $transferService = app(TransferWorkflowService::class);

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $isSource = $user->classe_id === $transfer->source_class_id && $transfer->status === 'EN_ATTENTE_SOURCE';
        $isAccueil = $user->classe_id === $transfer->target_class_id && $transfer->status === 'EN_ATTENTE_ACCUEIL';

        if (!$isSource && !$isAccueil) {
            return redirect()->back()->with('error', 'Non autorise');
        }

        try {
            $updateData = [
                'status' => 'REFUSEE',
                'refusal_reason' => $validated['reason'],
            ];

            if ($isSource) {
                $updateData['validated_by_source_id'] = $user->id;
                $updateData['validated_by_source_at'] = now();
            } else {
                $updateData['validated_by_accueil_id'] = $user->id;
                $updateData['validated_by_accueil_at'] = now();
            }

            $transfer->update($updateData);
            $transferService->releaseTransferLock($transfer);

            return redirect()->back()->with('success', 'Demande refusee');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Erreur : ' . $e->getMessage());
        }
    }

    private function transformTransfer(ClassTransferRequest $transfer, User $user): array
    {
        $requiresSourceApproval = (int) $user->classe_id === (int) $transfer->source_class_id
            && $transfer->status === 'EN_ATTENTE_SOURCE';
        $requiresAccueilApproval = (int) $user->classe_id === (int) $transfer->target_class_id
            && $transfer->status === 'EN_ATTENTE_ACCUEIL';
        $requiresAction = $requiresSourceApproval || $requiresAccueilApproval;
        $waitingOnOtherClass = !$requiresAction
            && $transfer->status === 'EN_ATTENTE_ACCUEIL'
            && (int) $transfer->validated_by_source_id === (int) $user->id;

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

        // Classe source (toujours remplie)
        $classeSource = $transfer->sourceClass;
        if (!$classeSource && $sourceFamily) {
            $classeSource = $sourceFamily->classe;
        }
        if (!$classeSource && $transfer->user) {
            $classeSource = $transfer->user->classe;
        }
        $classeSourceData = $classeSource ? [
            'id' => $classeSource->id,
            'nom' => $classeSource->nom,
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
            'requires_action' => $requiresAction,
            'approval_stage' => $requiresSourceApproval ? 'source' : ($requiresAccueilApproval ? 'accueil' : null),
            'waiting_on_other_class' => $waitingOnOtherClass,
            'created_by_me' => (int) $transfer->created_by_id === (int) $user->id,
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

    private function isExternalTransfer(ClassTransferRequest $transfer): bool
    {
        return $transfer->transfer_mode === 'external' || !$transfer->target_class_id;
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
