<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Liste des inscriptions baptême et première communion</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
        }
        table {
            border-collapse: collapse;
            width: 100%;
        }
        td, th {
            border: 1px solid #ccc;
            padding: 7px;
        }
        h1 {
            font-size: 19px;
        }
        .header {
            margin-bottom: 20px;
        }
        .section {
            margin-top: 20px;
        }
        .status {
            font-weight: bold;
        }
        .badge {
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
        }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-danger { background: #f8d7da; color: #721c24; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
    </style>
</head>
@php
    // Libellés français : aucun statut ni type technique ne doit apparaître en brut.
    $etatsListe = [
        'brouillon' => 'Brouillon',
        'bureau' => 'En cours de validation au bureau des conducteurs',
        'pasteur' => 'En cours de validation par le pasteur',
        'validee' => 'Validée',
        'refusee' => 'Refusée',
        'retour_conducteur' => 'Renvoyée au conducteur',
        'retour_bureau' => 'Renvoyée au bureau des conducteurs',
    ];
    $etatsActions = [
        'transmission_bureau' => 'Liste transmise au bureau des conducteurs',
        'transmission_pasteur' => 'Liste transmise au pasteur',
        'decision_candidat_pasteur' => 'Décision du pasteur sur le candidat',
        'refus_candidat' => 'Candidat refusé par le bureau des conducteurs',
        'valider_conducteur' => 'Liste validée par le conducteur',
        'refuser_conducteur' => 'Liste refusée par le conducteur',
        'retourner_conducteur' => 'Liste renvoyée au conducteur',
        'valider_bureau' => 'Liste validée par le bureau des conducteurs',
        'refuser_bureau' => 'Liste refusée par le bureau des conducteurs',
        'retourner_bureau' => 'Liste renvoyée au bureau des conducteurs',
        'valider_pasteur' => 'Liste validée par le pasteur',
        'refuser_pasteur' => 'Liste refusée par le pasteur',
        'retourner_pasteur' => 'Liste renvoyée au pasteur',
        'archivage_campagne' => 'Campagne archivée',
        'archivage' => 'Archivage',
    ];
    $typesSacrement = [
        'bapteme' => 'Baptême',
        'premiere_communion' => 'Première communion',
        'bapteme_premiere_communion' => 'Baptême et première communion',
    ];
    $formaterDateJournal = function ($date) {
        if (empty($date)) {
            return '';
        }
        try {
            return \Carbon\Carbon::parse($date)->format('d/m/Y H:i');
        } catch (\Throwable $e) {
            return (string) $date;
        }
    };
@endphp
<body>
    <div class="header">
        <h1>Inscriptions baptême et première communion</h1>
        <p>{{ $liste->campagne?->titre ?? 'Campagne non renseignée' }} — Classe {{ $liste->classe?->nom ?? '—' }} — Version {{ $liste->version }}</p>
        <p>État : <span class="status">{{ $etatsListe[mb_strtolower((string) ($liste->statut ?? ''))] ?? ucfirst(mb_strtolower((string) ($liste->statut ?? '—'))) }}</span>. Liste figée à la transmission.</p>
    </div>

    <table>
        <thead>
            <tr>
                <th>Référence</th>
                <th>Candidat</th>
                <th>Sacrement</th>
                <th>Contrôle effectué le</th>
                <th>Décision individuelle</th>
            </tr>
        </thead>
        <tbody>
            @foreach($liste->candidats as $c)
            <tr>
                <td>{{ $c['reference'] ?? '' }}</td>
                <td>{{ $c['nom'] ?? '' }}</td>
                <td>{{ $typesSacrement[mb_strtolower((string) ($c['type'] ?? ''))] ?? ucfirst(mb_strtolower((string) ($c['type'] ?? '—'))) }}</td>
                <td>
                    @if(isset($c['controle']['observe_le']))
                        {{ \Carbon\Carbon::parse($c['controle']['observe_le'])->format('d/m/Y') }}
                    @else
                        —
                    @endif
                </td>
                <td>
                    @php
                        $decision = 'Suit la décision de la liste';
                        $badgeClass = 'badge-info';

                        if (collect($liste->journal)->contains(fn ($e) => ($e['action'] ?? '') === 'refus_candidat' && (int) ($e['candidat_id'] ?? 0) === (int) $c['id'])) {
                            $decision = 'Refusé par le bureau';
                            $badgeClass = 'badge-danger';
                        } elseif ($candidatDecision = collect($liste->journal)->last(fn ($e) => ($e['action'] ?? '') === 'decision_candidat_pasteur' && (int) ($e['candidat_id'] ?? 0) === (int) $c['id'])) {
                            $decision = $candidatDecision['decision'] === 'valider' ? 'Admis par le pasteur' : 'Refusé par le pasteur';
                            $badgeClass = $candidatDecision['decision'] === 'valider' ? 'badge-success' : 'badge-danger';
                        }
                    @endphp
                    <span class="badge {{ $badgeClass }}">{{ $decision }}</span>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="section">
        <h2>Décisions</h2>
        @foreach($liste->journal as $e)
            <p>{{ $formaterDateJournal($e['date'] ?? null) }} — {{ $e['acteur'] ?? '' }} : {{ $etatsActions[mb_strtolower((string) ($e['action'] ?? ''))] ?? ucfirst(mb_strtolower((string) ($e['action'] ?? '—'))) }}. {{ $e['commentaire'] ?? '' }}</p>
        @endforeach
    </div>
</body>
</html>