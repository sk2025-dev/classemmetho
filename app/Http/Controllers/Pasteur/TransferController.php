<?php

namespace App\Http\Controllers\Pasteur;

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

        // Le pasteur voit tous les transferts de la paroisse (tous les transferts)
        $transfers = ClassTransferRequest::with($withRelations)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function (ClassTransferRequest $transfer) {
                return $this->transformTransferForPasteur($transfer);
            });

        // Le pasteur voit tous les membres de la paroisse (sauf lui-même et les responsables)
        $members = User::where('id', '!=', $user->id)
            ->where('is_family_responsible', false)
            ->where(function ($q) {
                $q->whereNull('role')
                    ->orWhereNotIn('role', ['admin', 'pasteur']);
            })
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

        $family = $user->family_id
            ? $transferService->hydrateFamiliesTransferState([Family::find($user->family_id)])->first()
            : null;

        $classes = Classe::orderBy('nom')->get(['id', 'nom']);

        // Toutes les familles sauf la sienne pour le rattachement
        $families = Family::when($family, fn ($q) => $q->where('id', '!=', $family->id))
            ->with(['responsable:id,nom,prenom'])
            ->orderBy('nom')
            ->get(['id', 'nom', 'code_famille', 'responsable_id'])
            ->map(fn ($f) => [
                'id' => $f->id,
                'nom' => $f->nom,
                'code_famille' => $f->code_famille,
                'responsable' => $f->responsable
                    ? trim($f->responsable->prenom . ' ' . $f->responsable->nom)
                    : null,
            ]);

        // Transferts externes hors-communauté en attente de validation pasteur
        $externalPending = ClassTransferRequest::with([
            'user', 'family', 'sourceClass', 'createdBy',
        ])
            ->where('statut', 'EN_ATTENTE_PASTEUR')
            ->where('mode_transfert', 'external')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn ($t) => [
                'id'                  => $t->id,
                'reference'           => $t->reference,
                'status'              => $t->statut,
                'type'                => $t->type,
                'transfer_mode'       => 'external',
                'reason'              => $t->motif,
                'member'              => $t->user ? ['id' => $t->user->id, 'name' => $t->user->nom . ' ' . $t->user->prenom] : null,
                'family'              => $t->family ? ['id' => $t->family->id, 'name' => $t->family->nom] : null,
                'classe_source'       => $t->sourceClass ? ['id' => $t->sourceClass->id, 'nom' => $t->sourceClass->nom] : null,
                'destination_city'    => $t->ville_destination,
                'destination_church'  => $t->eglise_destination,
                'external_destination'=> implode(' - ', array_filter([$t->eglise_destination, $t->ville_destination])) ?: null,
                'created_at'          => $t->created_at?->format('Y-m-d H:i'),
                'created_by'          => $t->createdBy ? $t->createdBy->nom . ' ' . $t->createdBy->prenom : null,
            ]);

        return Inertia::render('Pasteur/TableauBordTransferts', [
            'transfers'       => $transfers,
            'externalPending' => $externalPending,
            'classes'         => $classes,
            'families'        => $families,
            'members'         => $members,
            'family'          => $family,
            'auth'            => ['user' => $user],
        ]);
    }

    public function approve($id)
    {
        $transfer = ClassTransferRequest::findOrFail($id);

        if ($transfer->statut !== 'EN_ATTENTE_PASTEUR') {
            return redirect()->back()->with('error', 'Cette demande ne peut pas être approuvée à ce stade.');
        }

        try {
            DB::beginTransaction();

            $transfer->update([
                'statut'                   => 'TERMINEE',
                'validateur_accueil_id'    => Auth::id(),
                'date_validation_accueil'  => now(),
            ]);

            app(TransferWorkflowService::class)->completeTransfer($transfer);

            DB::commit();
            return redirect()->back()->with('success', 'Sortie externe validée et clôturée.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Erreur : ' . $e->getMessage());
        }
    }

    public function refuse(Request $request, $id)
    {
        $transfer = ClassTransferRequest::findOrFail($id);

        if ($transfer->statut !== 'EN_ATTENTE_PASTEUR') {
            return redirect()->back()->with('error', 'Cette demande ne peut pas être refusée à ce stade.');
        }

        $request->validate(['reason' => 'required|string|max:500']);

        try {
            $transfer->update([
                'statut'                   => 'REFUSEE',
                'motif_refus'              => $request->reason,
                'validateur_accueil_id'    => Auth::id(),
                'date_validation_accueil'  => now(),
            ]);

            app(TransferWorkflowService::class)->releaseTransferLock($transfer);

            return redirect()->back()->with('success', 'Demande refusée.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Erreur : ' . $e->getMessage());
        }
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
            'family_id' => [
                Rule::requiredIf(fn () => $request->input('type') === 'family'),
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

        try {
            DB::beginTransaction();

            $member = null;
            $family = null;

            // Pour les transferts de membre (émancipation, rattachement, transfert membre)
            if (in_array($validated['type'], ['member', 'member_emancipation', 'member_attach'], true)) {
                $member = User::findOrFail($validated['user_id']);

                if ($member->is_family_responsible) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Le responsable de famille ne peut pas etre transfere seul. Utilisez le transfert de famille.');
                }

                if ($transferService->isTransferLocked($member) || $transferService->hasPendingTransferForMember($member)) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Ce membre est deja un ancien membre ou a un transfert en cours.');
                }

                $family = $member->family;
            } else {
                // Pour les transferts de famille
                if (!isset($validated['family_id'])) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Famille source requise pour un transfert de famille.');
                }
                $family = Family::findOrFail($validated['family_id']);

                if ($transferService->isTransferLocked($family) || $transferService->hasPendingTransferForFamily($family)) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Cette famille est deja un ancien dossier ou a un transfert en cours.');
                }
            }

            $sourceClassId = $member?->classe_id ?? $family?->classe_id ?? $user->classe_id;
            $isExternal = $validated['transfer_mode'] === 'external';
            $isNewType = in_array($validated['type'], ['member_emancipation', 'member_attach']);
            $targetClassId = $isNewType
                ? ($validated['target_class_id'] ?? $sourceClassId)
                : $validated['target_class_id'];

            if (!$isExternal && !$isNewType && (int) $targetClassId === (int) $sourceClassId) {
                DB::rollBack();
                return redirect()->back()->with('error', 'La classe d\'accueil doit etre differente de la classe source.');
            }

            if ($validated['type'] === 'member_attach') {
                $targetFamily = Family::findOrFail($validated['target_family_id']);
                $sourceFamilyId = $family?->id ?? $member?->family_id;
                if ((int) $targetFamily->id === (int) $sourceFamilyId) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'La famille cible doit être différente de la famille d\'origine.');
                }
            }

            if ($validated['type'] === 'member_emancipation' && $member) {
                $age = $member->date_naissance ? $member->date_naissance->age : null;
                if ($age === null || $age < 18) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Le membre doit être majeur (18 ans minimum) pour s\'émanciper.');
                }
            }

            // Pasteur = rôle supérieur → exécution directe (TERMINEE)
            $initialStatus = 'TERMINEE';

            $now = now();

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
                'validated_by_source_id' => $user->id,
                'validated_by_source_at' => $now,
                'validated_by_accueil_id' => $user->id,
                'validated_by_accueil_at' => $now,
            ];

            // Ajouter motif_type et autre_motif si les colonnes existent
            if (Schema::hasColumn('demandes_transfert_classe', 'motif_type')) {
                $createData['motif_type'] = $validated['motif_type'] ?? null;
            }
            if (Schema::hasColumn('demandes_transfert_classe', 'autre_motif')) {
                $createData['autre_motif'] = $validated['autre_motif'] ?? null;
            }

            $transfer = ClassTransferRequest::create($createData);

            // Exécution immédiate pour le pasteur
            $transferService->completeTransfer($transfer);

            DB::commit();

            $message = $isExternal
                ? "Sortie externe enregistree et cloturee avec succes (Ref: {$transfer->reference})."
                : "Transfert effectue avec succes (Ref: {$transfer->reference}).";

            return redirect()
                ->route('pasteur.transferts.index')
                ->with('success', $message);
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Erreur lors de la creation : ' . $e->getMessage());
        }
    }

    private function transformTransferForPasteur(ClassTransferRequest $transfer): array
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
