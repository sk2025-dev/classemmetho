<p>Bonjour <strong>{{ $acte->createur?->prenom }} {{ $acte->createur?->nom }}</strong>,</p>

<p>Nous avons le regret de vous informer que votre
    <strong>{{ $acte->isAnnonce() ? 'annonce' : 'demande d\'acte liturgique' }}</strong>
    a été <strong>refusée</strong> par
    {{ $acte->refuse_par ?: ($refusePar === 'conducteur' ? 'votre conducteur de classe' : 'le pasteur') }}.
</p>

<p>
    Type : <strong>{{ $acte->isAnnonce() ? 'Annonce' : ucfirst(str_replace('_', ' ', $acte->type_acte)) }}</strong>
    &mdash; Réf : <strong>{{ $acte->reference }}</strong>
    {{ $acte->classe ? '&mdash; Classe : <strong>' . $acte->classe->nom . '</strong>' : '' }}
</p>

@if($acte->motif_refus)
<p>Motif communiqué par {{ $acte->refuse_par ?: 'le décideur' }} : <em>{{ $acte->motif_refus }}</em></p>
@endif

<p>Si vous avez des questions, veuillez contacter votre conducteur de classe.</p>

<p>Que Dieu vous bénisse.</p>