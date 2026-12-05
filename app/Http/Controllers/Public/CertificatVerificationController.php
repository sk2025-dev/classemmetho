<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\ActeLiturgique;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CertificatVerificationController extends Controller
{
    /**
     * Page publique de vérification d'un certificat par sa référence.
     *
     * @param  string  $reference  Référence de l'acte (ex: ACT-20260223-123456)
     */
    public function show(Request $request, string $reference)
    {
        $acte = ActeLiturgique::with(['membre', 'classe', 'pasteur', 'conducteur'])
            ->where('reference', $reference)
            ->first();

        // Acte non trouvé
        if (! $acte) {
            return Inertia::render('Public/CertificatVerification', [
                'found' => false,
                'reference' => $reference,
                'message' => 'Aucun certificat ne correspond à cette référence.',
            ]);
        }

        // Seuls les actes avec certificat (baptême, mariage) et validés par le pasteur sont vérifiables
        $typeActe = strtolower((string) $acte->type_acte);
        $isCertificatType = in_array($typeActe, ['bapteme', 'mariage'], true);
        $validatedByPastorStatuses = ['VALIDEE', 'PUBLIEE', 'ARCHIVEE', 'CELEBRE', 'TERMINE'];
        $isValidated = in_array($acte->statut, $validatedByPastorStatuses, true) && !empty($acte->pasteur_id);

        // Pour le mariage, vérifier aussi la validation de la cérémonie
        $details = (array) ($acte->details ?? []);
        $ceremonyValidated = true;
        if ($typeActe === 'mariage') {
            $ceremonyStatut = $details['ceremonie_statut'] ?? null;
            $ceremonyValidated = in_array($ceremonyStatut, [
                'CEREMONIE_VALIDEE_PAR_PASTEUR',
                'CEREMONIE_VALIDE_PAR_PASTEUR',
            ], true);
        }

        // Pour le baptême, vérifier que la fiche liste a été envoyée
        $ficheBaptemeEnvoyee = true;
        if ($typeActe === 'bapteme') {
            $ficheSentFlag = $details['fiche_bapteme_envoyee'] ?? null;
            $ficheBaptemeEnvoyee = $ficheSentFlag === true || $ficheSentFlag === 1
                || (is_string($ficheSentFlag) && in_array(strtolower(trim($ficheSentFlag)), ['1', 'true'], true));
        }

        $isVerifiable = $isCertificatType && $isValidated && $ceremonyValidated && $ficheBaptemeEnvoyee;

        return Inertia::render('Public/CertificatVerification', [
            'found' => true,
            'verifiable' => $isVerifiable,
            'reference' => $acte->reference,
            'type_acte' => $acte->type_acte,
            'type_label' => $this->getTypeLabel($typeActe),
            'statut' => $acte->statut,
            'statut_label' => $this->getStatutLabel($acte->statut),
            'membre' => $acte->membre ? [
                'prenom' => $acte->membre->prenom,
                'nom' => $acte->membre->nom,
            ] : null,
            'date_souhaitee' => $acte->date_souhaitee?->format('d/m/Y'),
            'date_ceremonie' => $typeActe === 'mariage' && $details['date_souhaitee']
                ? \Carbon\Carbon::parse($details['date_souhaitee'])->format('d/m/Y')
                : null,
            'pasteur' => $acte->pasteur ? [
                'prenom' => $acte->pasteur->prenom,
                'nom' => $acte->pasteur->nom,
            ] : null,
            'conducteur' => $acte->conducteur ? [
                'prenom' => $acte->conducteur->prenom,
                'nom' => $acte->conducteur->nom,
            ] : null,
            'lieu_ceremonie' => $details['lieu_ceremonie'] ?? $details['lieu'] ?? null,
            'created_at' => $acte->created_at?->format('d/m/Y'),
            'not_verifiable_reason' => $isVerifiable ? null : $this->getNotVerifiableReason($acte, $isCertificatType, $isValidated, $ceremonyValidated, $ficheBaptemeEnvoyee),
        ]);
    }

    private function getTypeLabel(string $type): string
    {
        $labels = [
            'bapteme' => 'Baptême',
            'mariage' => 'Mariage',
            'naissance' => 'Présentation d\'enfant',
            'deces' => 'Décès',
            'premiere_communion' => 'Première Communion',
            'confirmation' => 'Confirmation',
        ];
        return $labels[$type] ?? $type;
    }

    private function getStatutLabel(string $statut): string
    {
        $labels = [
            'SOUMISE' => 'Soumise',
            'EN_ATTENTE_CONDUCTEUR' => 'En attente du conducteur',
            'TRANSMISE_AU_BUREAU_CONDUCTEUR' => 'Transmise au Bureau des Conducteurs',
            'TRANSMISE_AU_PASTEUR' => 'Transmise au pasteur',
            'VALIDEE' => 'Validée par le pasteur',
            'PUBLIEE' => 'Publiée',
            'CELEBRE' => 'Célébré',
            'TERMINE' => 'Terminé',
            'ARCHIVEE' => 'Archivée',
            'REFUSEE_PAR_CONDUCTEUR' => 'Refusée par le conducteur',
            'REFUSEE_PAR_BUREAU_CONDUCTEUR' => 'Refusée par le Bureau des Conducteurs',
            'REFUSEE_PAR_PASTEUR' => 'Refusée par le pasteur',
            'REFUSEE_PAR_ADMIN' => 'Refusée par l\'administrateur',
            'ARCHIVEE' => 'Archivée',
        ];
        return $labels[$statut] ?? $statut;
    }

    private function getNotVerifiableReason(ActeLiturgique $acte, bool $isCertificatType, bool $isValidated, bool $ceremonyValidated, bool $ficheBaptemeEnvoyee = true): string
    {
        if (! $isCertificatType) {
            return 'Seuls les actes de baptême et de mariage disposent d\'un certificat vérifiable.';
        }
        if (! $isValidated) {
            return 'Ce certificat n\'a pas encore été validé par le pasteur.';
        }
        if ($acte->type_acte === 'mariage' && ! $ceremonyValidated) {
            return 'La date de cérémonie n\'a pas encore été validée par le pasteur.';
        }
        if ($acte->type_acte === 'bapteme' && ! $ficheBaptemeEnvoyee) {
            return "Le certificat de baptême est disponible uniquement après l'envoi de la fiche liste baptêmes.";
        }
        return 'Ce certificat n\'est pas vérifiable pour le moment.';
    }
}