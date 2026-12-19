{{-- Export PDF de l'annuaire de la paroisse.
     Toutes les dates sont rendues en dd/mm/yyyy, aucun code technique brut. --}}
@php
    /** Formate une date ISO (Y-m-d) en date française ; toute autre valeur est conservée. */
    $dateFrancaise = function (?string $valeur): string {
        if (blank($valeur)) {
            return '—';
        }
        try {
            return \Carbon\Carbon::parse($valeur)->format('d/m/Y');
        } catch (\Throwable) {
            return $valeur;
        }
    };

    $colonnes = $colonnes ?? [];
    $data = $data ?? [];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Annuaire de la paroisse</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 15px; margin: 0 0 2px; }
        .sous-titre { font-size: 9px; color: #6b7280; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #1e3a5f; color: #fff; text-align: left; padding: 4px 5px; font-size: 8.5px; }
        td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        tr:nth-child(even) td { background: #f8fafc; }
        .pied { margin-top: 10px; font-size: 8px; color: #9ca3af; }
            /* Anti-debordement DomPDF : cassage des mots longs. */
        td, th { word-wrap: break-word; overflow-wrap: break-word; }
    </style>
</head>
<body>
    <h1>Annuaire de la paroisse</h1>
    <div class="sous-titre">
        {{ count($data) }} membre{{ count($data) > 1 ? 's' : '' }} —
        Édité le {{ now()->format('d/m/Y H:i') }}
    </div>

    @if (empty($data))
        <p>Aucun membre ne correspond aux filtres sélectionnés.</p>
    @else
        <table>
            <thead>
                <tr>
                    @foreach ($colonnes as [$libelle, $_cle])
                        <th>{{ $libelle }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($data as $membre)
                    <tr>
                        @foreach ($colonnes as [$libelle, $cle])
                            @php $valeur = $membre[$cle] ?? null; @endphp
                            <td>
                                @if ($cle === 'dateNaissance')
                                    {{ $dateFrancaise($valeur) }}
                                @else
                                    {{ blank($valeur) ? '—' : $valeur }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="pied">
        Document interne — diffusion réservée aux membres autorisés de la paroisse.
    </div>
</body>
</html>