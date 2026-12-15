<?php

namespace App\Services;

use App\Models\ActeLiturgique;
use App\Models\ActeLiturgiqueHistorique;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Mail\ActeSubmittedToConducteur;
use App\Mail\ActeValidatedToPasteur;
use App\Mail\ActeCertificateReadyToResponsable;
use App\Mail\ActeRefusedToCreateur;
use App\Mail\ActeValidatedToCreateur;
use App\Mail\ActeDecisionToConducteur;
use InvalidArgumentException;
use Illuminate\Support\Facades\Log;

class ActeLiturgiqueService
{
    public function notifyPastoralDecision(ActeLiturgique $acte, User $actor, bool $includeConductors = true): void
    {
        $users = User::whereIn('role', ['conducteur', 'bureau_conducteur'])->get();
        foreach ($users as $recipient) {
            $bureau = \App\Support\SacrementAccess::bureau($recipient);
            $classConductor = $includeConductors && $acte->classe_id && $recipient->role === 'conducteur' && (int) $recipient->classe_id === (int) $acte->classe_id;
            if (! $bureau && ! $classConductor) {
                continue;
            }
            Notification::create([
                'user_id' => $recipient->id, 'channel' => 'in_app', 'to' => $recipient->email ?? '',
                'subject' => 'Décision pastorale sur un acte',
                'body' => "Le pasteur {$actor->prenom} {$actor->nom} a enregistré la décision {$acte->statut} pour la demande {$acte->reference}.",
                'data' => ['link' => config('app.url').($bureau ? '/president-conducteurs/dashboard' : '/conducteur/liturgie'), 'acte_id' => $acte->id],
                'sent_at' => now(),
            ]);
        }
    }

    private const STATUTS = [
        'SOUMISE',
        'EN_ATTENTE_CONDUCTEUR',
        'TRANSMISE_AU_BUREAU_CONDUCTEUR',
        'REFUSEE_PAR_BUREAU_CONDUCTEUR',
        'TRANSMISE_AU_PASTEUR',
        'VALIDEE',
        'PUBLIEE',
        'CELEBRE',
        'TERMINE',
        'ANNULEE',
        'REFUSEE_PAR_CONDUCTEUR',
        'REFUSEE_PAR_PASTEUR',
        'REFUSEE_PAR_ADMIN',
        'ARCHIVEE',
    ];

    /**
     * Crée un acte et son entrée d'historique initiale.
     */
    public function create(array $data, User $actor): ActeLiturgique
    {
        if (in_array($data['type_acte'] ?? '', CampagneSacrementService::TYPES_GATED, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['type_acte' => 'Utilisez le module Baptême et première communion. Seul le responsable de famille initie les inscriptions.']);
        }
        $data['reference'] = $data['reference'] ?? $this->generateReference();
        $data['created_by'] = $data['created_by'] ?? $actor->id;
        $data['statut'] = $data['statut'] ?? 'SOUMISE';

        if (!in_array($data['statut'], self::STATUTS, true)) {
            throw new InvalidArgumentException('Statut initial invalide.');
        }

        // duplicate prevention at service level as well in case other callers
        if (!empty($data['membre_id']) && !empty($data['type_acte'])) {
            // Pour les types répétables (naissance, mariage), on ne bloque pas
            // si l'acte précédent est déjà CELEBRE ou TERMINE — un parent peut
            // présenter plusieurs enfants, un veuf peut se remarier, etc.
            $typesRepetables = ['naissance', 'mariage'];
            $blockingStatuts = ActeLiturgique::statutsBloquantNouvelleDemande();
            if (in_array($data['type_acte'], $typesRepetables, true)) {
                $blockingStatuts = array_values(array_diff($blockingStatuts, [
                    ActeLiturgique::STATUT_CELEBRE,
                    ActeLiturgique::STATUT_TERMINE,
                ]));
            }
            $exists = ActeLiturgique::query()
                ->where('membre_id', $data['membre_id'])
                ->where('type_acte', $data['type_acte'])
                ->whereIn('statut', $blockingStatuts)
                ->exists();
            if ($exists) {
                throw new InvalidArgumentException('Demande deja en cours pour ce membre et ce type.');
            }
        }

        return DB::transaction(function () use ($data, $actor) {
            $acte = ActeLiturgique::create($data);

            ActeLiturgiqueHistorique::create([
                'acte_id' => $acte->id,
                'statut_precedent' => null,
                'statut_nouveau' => $acte->statut,
                'acteur_id' => $actor->id,
                'commentaire' => 'Création de la demande',
            ]);

            // notify conducteurs for this class
            if ($actor->role === 'pasteur' && $acte->statut === 'VALIDEE') {
                $this->notifyPastoralDecision($acte, $actor);
            } elseif (!empty($acte->classe_id)) {
                $conducteurs = User::query()
                    ->where('role', 'conducteur')
                    ->where('classe_id', $acte->classe_id)
                    ->whereNotNull('email')
                    ->get();
                foreach ($conducteurs as $cond) {
                    $this->queueMailSafely($cond->email, new ActeSubmittedToConducteur($acte), 'ActeSubmittedToConducteur');
                    // create an in-app notification for the conducteur
                    try {
                        Notification::create([
                            'user_id' => $cond->id,
                            'channel' => 'in_app',
                            'to' => $cond->email,
                            'subject' => 'Nouvelle demande',
                            'body' => "Nouvelle demande de {$acte->createur?->prenom} {$acte->createur?->nom} (Réf {$acte->reference})",
                            'data' => ['link' => config('app.url') . ($acte->isAnnonce() ? '/conducteur/annonces/' . $acte->id : '/conducteur/liturgie/' . $acte->id)],
                            'sent_at' => now(),
                        ]);
                    } catch (\Exception $e) {
                        // swallow so notification failure doesn't break flow
                    }
                }
            }

            return $acte;
        });
    }

    /**
     * Transitionne le statut de l'acte en appliquant les règles de workflow.
     */
    public function transitionStatut(
        ActeLiturgique $acte,
        string $newStatus,
        User $actor,
        ?string $commentaire = null,
        ?array $extraDetails = null
    ): ActeLiturgique {
        if (in_array($acte->type_acte, CampagneSacrementService::TYPES_GATED, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['statut' => 'Utilisez le circuit de validation des listes de sacrements.']);
        }
        if (!in_array($newStatus, self::STATUTS, true)) {
            throw new InvalidArgumentException('Nouveau statut invalide.');
        }

        $currentStatus = $acte->statut;
        $role = $actor->role;

        // Le conducteur désigné président des conducteurs agit comme bureau_conducteur
        // lorsqu'il valide/refuse une demande transmise au Bureau.
        // Utilise la méthode hasFonction qui vérifie fonction principale + multi-fonctions (pivot)
        $actingAsBureau = false;
        if ($role === 'conducteur'
            && $currentStatus === 'TRANSMISE_AU_BUREAU_CONDUCTEUR'
            && in_array($newStatus, ['TRANSMISE_AU_PASTEUR', 'REFUSEE_PAR_BUREAU_CONDUCTEUR'], true)
        ) {
            // Utilise hasFonction qui vérifie fonction principale + multi-fonctions (pivot)
            // Gestion robuste : insensible à la casse, accents, trim
            $actingAsBureau = $actor->hasFonction('président des conducteurs');
        }

        // Un membre du Bureau des conducteurs reste conducteur de sa classe :
        // sur une demande pas encore transmise, il agit comme conducteur.
        $actingAsConducteur = $role === 'bureau_conducteur'
            && in_array($currentStatus, ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR'], true);

        $effectiveRole = $actingAsBureau ? 'bureau_conducteur' : ($actingAsConducteur ? 'conducteur' : $role);

        if (!$this->canTransition($currentStatus, $newStatus, $effectiveRole)) {
            throw new InvalidArgumentException("Transition interdite: {$currentStatus} -> {$newStatus} ({$role})");
        }

        $acte = DB::transaction(function () use ($acte, $newStatus, $actor, $commentaire, $currentStatus, $extraDetails, $actingAsBureau, $actingAsConducteur) {
            $update = ['statut' => $newStatus];

            if (($actor->role === 'conducteur' && !$actingAsBureau) || $actingAsConducteur) {
                $update['conducteur_id'] = $actor->id;
                if ($commentaire !== null && trim((string) $commentaire) !== '') {
                    $update['note_conducteur'] = $commentaire;
                }
            }

            if (($actor->role === 'bureau_conducteur' && !$actingAsConducteur) || $actingAsBureau || $actor->role === 'admin') {
                $update['bureau_conducteur_id'] = $actor->id;
                if ($commentaire !== null && trim((string) $commentaire) !== '') {
                    $update['note_admin'] = $commentaire;
                }
            }

            if ($actor->role === 'pasteur') {
                $update['pasteur_id'] = $actor->id;
                if ($commentaire !== null && trim((string) $commentaire) !== '') {
                    $update['note_pastorale'] = $commentaire;
                }

                if ($newStatus === 'VALIDEE' && strtolower((string) $acte->type_acte) === 'deces') {
                    if ($acte->membre_id) {
                        $membre = User::find($acte->membre_id);
                        if ($membre) {
                            $details = (array) ($acte->details ?? []);
                            $membre->update([
                                'is_deceased' => true,
                                'status'      => 'inactive',
                                'deceased_at' => $details['date_deces'] ?? now()->toDateString(),
                                'acte_deces_id' => $acte->id,
                            ]);
                        }
                    }
                }

                if ($newStatus === 'VALIDEE' && strtolower((string) $acte->type_acte) === 'mariage' && is_array($extraDetails)) {
                    $details = (array) ($acte->details ?? []);
                    $hasExtra = false;
                    if (!empty($extraDetails['date_souhaitee'])) {
                        $details['date_souhaitee'] = $extraDetails['date_souhaitee'];
                        $update['date_souhaitee'] = $extraDetails['date_souhaitee'];
                        $hasExtra = true;
                    }
                    if (!empty($extraDetails['ceremonie_creneau'])) {
                        $details['ceremonie_creneau'] = $extraDetails['ceremonie_creneau'];
                        $hasExtra = true;
                    }
                    if (!empty($extraDetails['lieu_ceremonie'])) {
                        $details['lieu_ceremonie'] = $extraDetails['lieu_ceremonie'];
                        $hasExtra = true;
                    }
                    if (!empty($extraDetails['temoins'])) {
                        $details['temoins'] = $extraDetails['temoins'];
                        $hasExtra = true;
                    }
                    if ($hasExtra) {
                        $update['details'] = $details;
                    }
                }
            }

            $acte->update($update);

            ActeLiturgiqueHistorique::create([
                'acte_id' => $acte->id,
                'statut_precedent' => $currentStatus,
                'statut_nouveau' => $newStatus,
                'acteur_id' => $actor->id,
                'commentaire' => $commentaire,
            ]);

            // Automatiser la publication des annonces validées
            if ($newStatus === 'VALIDEE' && $acte->isAnnonce()) {
                $acte->update([
                    'statut' => 'PUBLIEE',
                    'date_publication' => now(),
                    'publiee_par' => $actor->id,
                ]);

                ActeLiturgiqueHistorique::create([
                    'acte_id' => $acte->id,
                    'statut_precedent' => 'VALIDEE',
                    'statut_nouveau' => 'PUBLIEE',
                    'acteur_id' => $actor->id,
                    'commentaire' => 'Publication automatique après validation',
                ]);
            }

            return $acte->fresh();
        });

        // notifications outside transaction

        // bureau_conducteur notifié quand conducteur transmet (actes liturgiques)
        if ($effectiveRole === 'conducteur' && $newStatus === 'TRANSMISE_AU_BUREAU_CONDUCTEUR') {
            $bureauUsers = User::query()
                ->where('role', 'bureau_conducteur')
                ->whereNotNull('email')
                ->get();
            foreach ($bureauUsers as $b) {
                try {
                    Notification::create([
                        'user_id' => $b->id,
                        'channel' => 'in_app',
                        'to'      => $b->email,
                        'subject' => 'Demande transmise au Bureau',
                        'body'    => "Une demande a été transmise par le conducteur (Réf {$acte->reference})",
                        'data'    => ['link' => config('app.url') . '/bureau-conducteur/liturgie'],
                        'sent_at' => now(),
                    ]);
                } catch (\Exception $e) {
                    // ignore
                }
            }
        }

        // pasteur notifié quand bureau_conducteur (ou président des conducteurs) transmet
        if (($actor->role === 'bureau_conducteur' || $actingAsBureau) && $newStatus === 'TRANSMISE_AU_PASTEUR') {
            $pasteurs = User::query()
                ->where('role', 'pasteur')
                ->whereNotNull('email')
                ->get();
            foreach ($pasteurs as $p) {
                $this->queueMailSafely($p->email, new ActeValidatedToPasteur($acte), 'ActeValidatedToPasteur');
                try {
                    Notification::create([
                        'user_id' => $p->id,
                        'channel' => 'in_app',
                        'to'      => $p->email,
                        'subject' => 'Demande transmise au Pasteur',
                        'body'    => "Une demande a été validée par le Bureau des Conducteurs (Réf {$acte->reference})",
                        'data'    => ['link' => config('app.url') . ($acte->isAnnonce() ? '/pasteur/annonces/' . $acte->id : '/pasteur/liturgie/' . $acte->id)],
                        'sent_at' => now(),
                    ]);
                } catch (\Exception $e) {
                    // ignore
                }
            }
        }

        // pasteur notifié quand conducteur transmet une ANNONCE directement
        if ($effectiveRole === 'conducteur' && $newStatus === 'TRANSMISE_AU_PASTEUR') {
            $pasteurs = User::query()
                ->where('role', 'pasteur')
                ->whereNotNull('email')
                ->get();
            foreach ($pasteurs as $p) {
                $this->queueMailSafely($p->email, new ActeValidatedToPasteur($acte), 'ActeValidatedToPasteur');
                try {
                    Notification::create([
                        'user_id' => $p->id,
                        'channel' => 'in_app',
                        'to'      => $p->email,
                        'subject' => 'Demande transmise',
                        'body'    => "Une annonce a été transmise par {$acte->createur?->prenom} {$acte->createur?->nom} (Réf {$acte->reference})",
                        'data'    => ['link' => config('app.url') . '/pasteur/annonces/' . $acte->id],
                        'sent_at' => now(),
                    ]);
                } catch (\Exception $e) {
                    // ignore
                }
            }
        }

        // email au créateur quand refus conducteur, bureau, pasteur ou admin
        if (in_array($newStatus, ['REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_BUREAU_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR', 'REFUSEE_PAR_ADMIN'], true)) {
            $owner = $acte->createur;
            if ($owner && $owner->email) {
                $refusePar = match ($newStatus) {
                    'REFUSEE_PAR_CONDUCTEUR'        => 'conducteur',
                    'REFUSEE_PAR_BUREAU_CONDUCTEUR' => 'Bureau des Conducteurs',
                    'REFUSEE_PAR_ADMIN'             => 'administrateur',
                    default                         => 'pasteur',
                };
                $this->queueMailSafely($owner->email, new ActeRefusedToCreateur($acte, $refusePar), 'ActeRefusedToCreateur');
                try {
                    Notification::create([
                        'user_id' => $owner->id,
                        'channel' => 'in_app',
                        'to'      => $owner->email,
                        'subject' => 'Votre demande a été refusée',
                        'body'    => "Votre demande (Réf {$acte->reference}) a été refusée par le {$refusePar}.",
                        'data'    => ['link' => config('app.url') . '/membre-famille/liturgie'],
                        'sent_at' => now(),
                    ]);
                } catch (\Exception $e) {
                    // ignore
                }
            }
        }

        // email au créateur quand le pasteur valide (VALIDEE)
        if ($actor->role === 'pasteur' && $newStatus === 'VALIDEE') {
            $owner = $acte->createur;
            if ($owner && $owner->email) {
                $this->queueMailSafely($owner->email, new ActeValidatedToCreateur($acte), 'ActeValidatedToCreateur');
                try {
                    Notification::create([
                        'user_id' => $owner->id,
                        'channel' => 'in_app',
                        'to'      => $owner->email,
                        'subject' => 'Votre demande a été validée',
                        'body'    => "Votre demande (Réf {$acte->reference}) a été validée par le pasteur.",
                        'data'    => ['link' => config('app.url') . '/membre-famille/liturgie'],
                        'sent_at' => now(),
                    ]);
                } catch (\Exception $e) {
                    // ignore
                }
            }
        }

        // email au conducteur quand le pasteur valide ou refuse
        if ($actor->role === 'pasteur' && in_array($newStatus, ['VALIDEE', 'REFUSEE_PAR_PASTEUR'], true)) {
            $conducteurs = User::query()
                ->where('role', 'conducteur')
                ->where('classe_id', $acte->classe_id)
                ->whereNotNull('email')
                ->get();
            $decision = $newStatus === 'VALIDEE' ? 'validee' : 'refusee';
            foreach ($conducteurs as $cond) {
                $this->queueMailSafely($cond->email, new ActeDecisionToConducteur($acte, $decision), 'ActeDecisionToConducteur');
                try {
                    $label = $decision === 'validee' ? 'validée' : 'refusée';
                    Notification::create([
                        'user_id' => $cond->id,
                        'channel' => 'in_app',
                        'to'      => $cond->email,
                        'subject' => "Décision pastorale : demande {$label}",
                        'body'    => "La demande (Réf {$acte->reference}) de {$acte->createur?->prenom} {$acte->createur?->nom} a été {$label} par le pasteur.",
                        'data'    => ['link' => config('app.url') . '/conducteur/liturgie'],
                        'sent_at' => now(),
                    ]);
                } catch (\Exception $e) {
                    // ignore
                }
            }
        }

        if ($actor->role === 'pasteur' && in_array($newStatus, ['VALIDEE', 'REFUSEE_PAR_PASTEUR'], true)) {
            $this->notifyPastoralDecision($acte, $actor, false);
        }

        // responsable family email when acte celebrated or finished
        if (in_array($newStatus, ['CELEBRE', 'TERMINE'], true)) {
            $owner = $acte->createur;
            if ($owner && $owner->email) {
                $this->queueMailSafely($owner->email, new ActeCertificateReadyToResponsable($acte), 'ActeCertificateReadyToResponsable');
                try {
                    Notification::create([
                        'user_id' => $owner->id,
                        'channel' => 'in_app',
                        'to' => $owner->email,
                        'subject' => 'Votre demande est prête',
                        'body' => "Votre demande (Réf {$acte->reference}) est prête. Cliquez pour voir la fiche.",
                        'data' => ['link' => config('app.url') . '/responsable/liturgie/' . $acte->id],
                        'sent_at' => now(),
                    ]);
                } catch (\Exception $e) {
                    // ignore
                }
            }
        }

        return $acte;
    }

    /**
     * Vérifie les transitions autorisées selon le rôle.
     */
    public function canTransition(string $from, string $to, string $role): bool
    {
        $map = [
            'membre_famille' => [
                'SOUMISE' => ['ANNULEE'],
                'EN_ATTENTE_CONDUCTEUR' => ['ANNULEE'],
                'TRANSMISE_AU_BUREAU_CONDUCTEUR' => ['ANNULEE'],
                'REFUSEE_PAR_BUREAU_CONDUCTEUR' => [],
                'TRANSMISE_AU_PASTEUR' => ['ANNULEE'],
                'VALIDEE' => ['ANNULEE'],
                'REFUSEE_PAR_CONDUCTEUR' => [],
                'REFUSEE_PAR_PASTEUR' => [],
                'ARCHIVEE' => [],
            ],
            'responsable_famille' => [
                'SOUMISE' => ['ANNULEE'],
                'EN_ATTENTE_CONDUCTEUR' => ['ANNULEE'],
                'TRANSMISE_AU_BUREAU_CONDUCTEUR' => ['ANNULEE'],
                'REFUSEE_PAR_BUREAU_CONDUCTEUR' => [],
                'TRANSMISE_AU_PASTEUR' => ['ANNULEE'],
                'VALIDEE' => ['ANNULEE'],
                'REFUSEE_PAR_CONDUCTEUR' => [],
                'REFUSEE_PAR_PASTEUR' => [],
                'ARCHIVEE' => [],
            ],
            'conducteur' => [
                // actes liturgiques → bureau des conducteurs en intermédiaire
                'SOUMISE'                        => ['EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', 'REFUSEE_PAR_CONDUCTEUR'],
                'EN_ATTENTE_CONDUCTEUR'          => ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'REFUSEE_PAR_CONDUCTEUR'],
                // annonces : conducteur peut toujours envoyer directement au pasteur
                'TRANSMISE_AU_BUREAU_CONDUCTEUR' => [],
                'REFUSEE_PAR_BUREAU_CONDUCTEUR'  => [],
                'TRANSMISE_AU_PASTEUR'           => [],
                'VALIDEE'                        => [],
                'REFUSEE_PAR_CONDUCTEUR'         => [],
                'REFUSEE_PAR_PASTEUR'            => [],
                'ARCHIVEE'                       => [],
            ],
            'bureau_conducteur' => [
                'SOUMISE'                        => [],
                'EN_ATTENTE_CONDUCTEUR'          => [],
                'TRANSMISE_AU_BUREAU_CONDUCTEUR' => ['TRANSMISE_AU_PASTEUR', 'REFUSEE_PAR_BUREAU_CONDUCTEUR', 'EN_ATTENTE_CONDUCTEUR', 'SOUMISE'],
                'REFUSEE_PAR_BUREAU_CONDUCTEUR'  => [],
                'TRANSMISE_AU_PASTEUR'           => [],
                'VALIDEE'                        => [],
                'REFUSEE_PAR_CONDUCTEUR'         => [],
                'REFUSEE_PAR_PASTEUR'            => [],
                'ARCHIVEE'                       => [],
            ],
            'pasteur' => [
                'SOUMISE'                        => [],
                'EN_ATTENTE_CONDUCTEUR'          => [],
                'TRANSMISE_AU_BUREAU_CONDUCTEUR' => [],
                'REFUSEE_PAR_BUREAU_CONDUCTEUR'  => [],
                'TRANSMISE_AU_PASTEUR'           => ['VALIDEE', 'REFUSEE_PAR_PASTEUR'],
                'VALIDEE'                        => ['PUBLIEE', 'CELEBRE', 'TERMINE', 'ARCHIVEE'],
                'PUBLIEE'                        => ['ARCHIVEE'],
                'CELEBRE'                        => ['ARCHIVEE'],
                'TERMINE'                        => ['ARCHIVEE'],
                'REFUSEE_PAR_CONDUCTEUR'         => [],
                'REFUSEE_PAR_PASTEUR'            => [],
                'ARCHIVEE'                       => [],
            ],
            'admin' => [
                // admin peut bypass le bureau si besoin
                'SOUMISE'                        => ['EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_ADMIN'],
                'EN_ATTENTE_CONDUCTEUR'          => ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_ADMIN'],
                'TRANSMISE_AU_BUREAU_CONDUCTEUR' => ['TRANSMISE_AU_PASTEUR', 'REFUSEE_PAR_BUREAU_CONDUCTEUR', 'REFUSEE_PAR_ADMIN'],
                'REFUSEE_PAR_BUREAU_CONDUCTEUR'  => [],
                'TRANSMISE_AU_PASTEUR'           => ['VALIDEE', 'REFUSEE_PAR_PASTEUR', 'REFUSEE_PAR_ADMIN'],
                'VALIDEE'                        => ['PUBLIEE', 'CELEBRE', 'TERMINE', 'ARCHIVEE', 'REFUSEE_PAR_ADMIN'],
                'PUBLIEE'                        => ['ARCHIVEE'],
                'CELEBRE'                        => ['ARCHIVEE'],
                'TERMINE'                        => ['ARCHIVEE'],
                'REFUSEE_PAR_CONDUCTEUR'         => [],
                'REFUSEE_PAR_PASTEUR'            => [],
                'REFUSEE_PAR_ADMIN'              => [],
                'ARCHIVEE'                       => [],
            ],
        ];

        return in_array($to, $map[$role][$from] ?? [], true);
    }

    private function queueMailSafely(string $email, object $mailable, string $context): void
    {
        try {
            Mail::to($email)->queue($mailable);
        } catch (\Throwable $e) {
            Log::warning('Liturgy mail queue failed', [
                'context' => $context,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Génère une référence lisible du type ACT-20260223-123456.
     */
    public function generateReference(): string
    {
        return 'ACT-' . now()->format('Ymd-His') . '-' . random_int(100, 999);
    }

    /**
     * Vérifie si l'utilisateur peut télécharger le certificat PDF d'un acte.
     * Retourne ['allowed' => bool, 'reason' => ?string]
     */
    public function canDownloadCertificate(User $user, ActeLiturgique $acte): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;
        $role = $user->role;

        // Seuls baptême et mariage ont des certificats
        if (!in_array($typeActe, ['bapteme', 'mariage'], true)) {
            return ['allowed' => false, 'reason' => 'Un certificat PDF est disponible uniquement pour les actes de baptême et mariage.'];
        }

        // Le président des conducteurs (rôle president_conducteurs avec fonction "Président des conducteurs")
        // agit comme bureau_conducteur pour les téléchargements
        $effectiveRole = $this->getEffectiveRoleForBureau($user, $role);

        // Règles par rôle
        return match ($effectiveRole) {
            'membre_famille', 'responsable_famille' => $this->canDownloadCertificateForFamille($acte, $user),
            'conducteur' => $this->canDownloadCertificateForConducteur($acte, $user),
            'pasteur' => $this->canDownloadCertificateForPasteur($acte, $user),
            'bureau_conducteur' => $this->canDownloadCertificateForBureau($acte),
            'admin' => ['allowed' => true, 'reason' => null],
            default => ['allowed' => false, 'reason' => 'Rôle non autorisé.'],
        };
    }

    /**
     * Vérifie si l'utilisateur peut télécharger la fiche PDF d'un acte.
     * Retourne ['allowed' => bool, 'reason' => ?string]
     */
    public function canDownloadFiche(User $user, ActeLiturgique $acte): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;
        $role = $user->role;

        // Types disposant d'une fiche PDF. Les règles par rôle ci-dessous restent
        // seules juges du statut requis (ex. conducteur/pasteur : naissance et décès).
        $typesAvecFiche = [
            'naissance', 'deces', 'mariage',
            'bapteme', 'premiere_communion', 'bapteme_premiere_communion',
            'priere', 'grace', 'annonce', 'generale', 'flash_info',
        ];
        if (!in_array($typeActe, $typesAvecFiche, true)) {
            return ['allowed' => false, 'reason' => "Aucune fiche PDF n'est prévue pour ce type d'acte."];
        }

        // Le président des conducteurs (rôle president_conducteurs avec fonction "Président des conducteurs")
        // agit comme bureau_conducteur pour les téléchargements
        $effectiveRole = $this->getEffectiveRoleForBureau($user, $role);

        // Règles par rôle
        return match ($effectiveRole) {
            'membre_famille', 'responsable_famille' => $this->canDownloadFicheForFamille($acte, $user),
            'conducteur' => $this->canDownloadFicheForConducteur($acte, $user),
            'pasteur' => $this->canDownloadFicheForPasteur($acte, $user),
            'bureau_conducteur' => $this->canDownloadFicheForBureau($acte),
            'admin' => ['allowed' => true, 'reason' => null],
            default => ['allowed' => false, 'reason' => 'Rôle non autorisé.'],
        };
    }

    // ─────────────────────────────────────────────────────────────────
    // Implémentations détaillées par rôle — CERTIFICAT
    // ─────────────────────────────────────────────────────────────────

    private function canDownloadCertificateForFamille(ActeLiturgique $acte, User $user): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;
        $isOwner = (int) $acte->created_by === (int) $user->id;
        $isFamilyMember = User::where('id', $acte->membre_id)
            ->where('family_id', $user->family_id)
            ->exists();

        if (!$isOwner && !$isFamilyMember) {
            return ['allowed' => false, 'reason' => 'Accès non autorisé à ce certificat.'];
        }

        // Pour baptême/mariage : certificat dispo après VALIDEE (pasteur a validé)
        if (in_array($statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true) && $acte->pasteur_id) {
            return ['allowed' => true, 'reason' => null];
        }

        return ['allowed' => false, 'reason' => 'Le certificat est disponible uniquement après validation du pasteur.'];
    }

    private function canDownloadCertificateForConducteur(ActeLiturgique $acte, User $user): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        if (!in_array($acte->classe_id, $classIds)) {
            return ['allowed' => false, 'reason' => 'Accès non autorisé à ce certificat.'];
        }

        // Pour baptême : dispo après VALIDEE
        if ($typeActe === 'bapteme') {
            if (in_array($statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
                return ['allowed' => true, 'reason' => null];
            }
            return ['allowed' => false, 'reason' => "Le certificat de baptême est disponible après validation du pasteur."];
        }

        // Pour mariage : dispo après CELEBRE/TERMINE
        if ($typeActe === 'mariage') {
            if (in_array($statut, ['CELEBRE', 'TERMINE'], true)) {
                return ['allowed' => true, 'reason' => null];
            }
            return ['allowed' => false, 'reason' => "Le certificat est disponible uniquement après l'acte effectué."];
        }

        return ['allowed' => false, 'reason' => 'Type d\'acte non supporté pour certificat.'];
    }

    private function canDownloadCertificateForPasteur(ActeLiturgique $acte, User $user): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;
        $details = (array) ($acte->details ?? []);

        // Conflit d'intérêt : pas de certificat pour sa propre famille
        if ($user->family_id && $acte->membre && $acte->membre->family_id === $user->family_id) {
            return ['allowed' => false, 'reason' => 'Accès interdit aux certificats de membres de votre famille.'];
        }

        $validatedByPastorStatuses = ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'];
        $isValidatedByPastor = in_array($statut, $validatedByPastorStatuses, true) && !empty($acte->pasteur_id);

        // Baptême : nécessite fiche_bapteme_envoyee
        if ($typeActe === 'bapteme') {
            if (!$isValidatedByPastor) {
                return ['allowed' => false, 'reason' => "Le certificat de baptême est disponible uniquement après validation par le pasteur."];
            }
            $ficheSentFlag = $details['fiche_bapteme_envoyee'] ?? null;
            $isFicheSent = $ficheSentFlag === true || $ficheSentFlag === 1
                || (is_string($ficheSentFlag) && in_array(strtolower(trim($ficheSentFlag)), ['1', 'true'], true));
            if (!$isFicheSent) {
                return ['allowed' => false, 'reason' => "Le certificat de baptême est disponible uniquement après l'envoi de la fiche liste baptêmes."];
            }
            return ['allowed' => true, 'reason' => null];
        }

        // Mariage : nécessite cérémonie validée
        if ($typeActe === 'mariage') {
            $dateValidatedMarriage = in_array($details['ceremonie_statut'] ?? null, [
                'CEREMONIE_VALIDEE_PAR_PASTEUR',
                'CEREMONIE_VALIDE_PAR_PASTEUR',
            ], true);
            if (!$dateValidatedMarriage) {
                return ['allowed' => false, 'reason' => "Le certificat de mariage est disponible uniquement après validation de la date de cérémonie."];
            }
            return ['allowed' => true, 'reason' => null];
        }

        return ['allowed' => false, 'reason' => 'Type d\'acte non supporté pour certificat.'];
    }

    private function canDownloadCertificateForBureau(ActeLiturgique $acte): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;

        // Bureau : même règles que conducteur pour la consultation
        if ($typeActe === 'bapteme') {
            if (in_array($statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
                return ['allowed' => true, 'reason' => null];
            }
            return ['allowed' => false, 'reason' => "Le certificat de baptême est disponible après validation du pasteur."];
        }

        if ($typeActe === 'mariage') {
            if (in_array($statut, ['CELEBRE', 'TERMINE'], true)) {
                return ['allowed' => true, 'reason' => null];
            }
            return ['allowed' => false, 'reason' => "Le certificat est disponible uniquement après l'acte effectué."];
        }

        return ['allowed' => false, 'reason' => 'Type d\'acte non supporté pour certificat.'];
    }

    // ─────────────────────────────────────────────────────────────────
    // Implémentations détaillées par rôle — FICHE
    // ─────────────────────────────────────────────────────────────────

    private function canDownloadFicheForFamille(ActeLiturgique $acte, User $user): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;
        $isOwner = (int) $acte->created_by === (int) $user->id;
        $isFamilyMember = User::where('id', $acte->membre_id)
            ->where('family_id', $user->family_id)
            ->exists();

        if (!$isOwner && !$isFamilyMember) {
            return ['allowed' => false, 'reason' => 'Accès non autorisé à cette fiche.'];
        }

        // Naissance : dispo après VALIDEE
        if ($typeActe === 'naissance') {
            if (in_array($statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
                return ['allowed' => true, 'reason' => null];
            }
            return ['allowed' => false, 'reason' => "La fiche est disponible uniquement après validation du pasteur."];
        }

        // Décès : dispo après VALIDEE
        if ($typeActe === 'deces') {
            if (in_array($statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
                return ['allowed' => true, 'reason' => null];
            }
            return ['allowed' => false, 'reason' => "La fiche est disponible uniquement après validation du pasteur."];
        }

        return ['allowed' => false, 'reason' => 'Type d\'acte non supporté pour fiche.'];
    }

    private function canDownloadFicheForConducteur(ActeLiturgique $acte, User $user): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;
        $classIds = $user->getManagedClasses()->pluck('id')->toArray();

        if (!in_array($acte->classe_id, $classIds)) {
            return ['allowed' => false, 'reason' => 'Accès non autorisé à cette fiche.'];
        }

        // Naissance : dispo dès TRANSMISE_AU_PASTEUR (plus large que famille)
        if ($typeActe === 'naissance') {
            if (in_array($statut, ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR', 'VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
                return ['allowed' => true, 'reason' => null];
            }
            return ['allowed' => false, 'reason' => "La fiche est disponible uniquement après validation de la demande."];
        }

        // Décès : dispo après VALIDEE
        if ($typeActe === 'deces') {
            if (in_array($statut, ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'], true)) {
                return ['allowed' => true, 'reason' => null];
            }
            return ['allowed' => false, 'reason' => "La fiche est disponible uniquement après validation du pasteur."];
        }

        return ['allowed' => false, 'reason' => 'Type d\'acte non supporté pour fiche.'];
    }

    private function canDownloadFicheForPasteur(ActeLiturgique $acte, User $user): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;
        $details = (array) ($acte->details ?? []);

        // Conflit d'intérêt
        if ($user->family_id && $acte->membre && $acte->membre->family_id === $user->family_id) {
            return ['allowed' => false, 'reason' => 'Accès interdit aux fiches de membres de votre famille.'];
        }

        $validatedByPastorStatuses = ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'];
        $isValidatedByPastor = in_array($statut, $validatedByPastorStatuses, true) && !empty($acte->pasteur_id);

        // Naissance/Décès : dispo après validation pasteur
        if (in_array($typeActe, ['naissance', 'deces'], true)) {
            if (!$isValidatedByPastor) {
                return ['allowed' => false, 'reason' => "La fiche est disponible uniquement après validation par le pasteur."];
            }
            return ['allowed' => true, 'reason' => null];
        }

        return ['allowed' => false, 'reason' => 'Type d\'acte non supporté pour fiche.'];
    }

    private function canDownloadFicheForBureau(ActeLiturgique $acte): array
    {
        $typeActe = strtolower((string) $acte->type_acte);
        $statut = $acte->statut;

        // Bureau (Président des conducteurs) : accès à la fiche pour TOUS les types d'actes
        // dès TRANSMISE_AU_BUREAU_CONDUCTEUR (car bureau_conducteur_id peut être null avant validation)
        // Statuts autorisés : TRANSMISE_AU_BUREAU_CONDUCTEUR, TRANSMISE_AU_PASTEUR, VALIDEE, PUBLIEE, ARCHIVE, CELEBRE, TERMINE,
        // REFUSEE_PAR_BUREAU_CONDUCTEUR, REFUSEE_PAR_PASTEUR
        $ficheAccessibleStatuts = [
            'TRANSMISE_AU_BUREAU_CONDUCTEUR',
            'TRANSMISE_AU_PASTEUR',
            'VALIDEE',
            'PUBLIEE',
            'ARCHIVEE',
            'CELEBRE',
            'TERMINE',
            'REFUSEE_PAR_BUREAU_CONDUCTEUR',
            'REFUSEE_PAR_PASTEUR',
        ];

        // Types d'actes qui ont une fiche conducteur (tous les actes liturgiques transmis au bureau)
        // La fiche conducteur est la fiche reçue du conducteur, disponible dès TRANSMISE_AU_BUREAU_CONDUCTEUR
        if (in_array($statut, $ficheAccessibleStatuts, true)) {
            return ['allowed' => true, 'reason' => null];
        }

        return ['allowed' => false, 'reason' => "La fiche est disponible après transmission au Bureau des Conducteurs."];
    }

    /**
     * Vérifie l'autorisation de télécharger un certificat et lève une exception si refus.
     */
    public function authorizeCertificateDownload(User $user, ActeLiturgique $acte): void
    {
        $result = $this->canDownloadCertificate($user, $acte);
        if (! $result['allowed']) {
            abort(422, $result['reason'] ?? 'Accès non autorisé au certificat.');
        }
    }

    /**
     * Vérifie l'autorisation de télécharger une fiche et lève une exception si refus.
     */
    public function authorizeFicheDownload(User $user, ActeLiturgique $acte): void
    {
        $result = $this->canDownloadFiche($user, $acte);
        if (! $result['allowed']) {
            abort(422, $result['reason'] ?? 'Accès non autorisé à la fiche.');
        }
    }

    /**
     * Détermine le rôle effectif pour l'accès au Bureau des conducteurs.
     * Un utilisateur avec is_president_conducteurs = true agit comme 'bureau_conducteur'.
     * La SEULE source de vérité est le booléen is_president_conducteurs.
     */
    private function getEffectiveRoleForBureau(User $user, string $role): string
    {
        if ($user->isPresidentConducteurs()) {
            return 'bureau_conducteur';
        }
        return $role;
    }
}
