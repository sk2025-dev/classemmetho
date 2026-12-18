@php
    // Registre : toutes les clés sont protégées (snapshot JSON ancien ou incomplet
    // ne doit jamais provoquer d'erreur) et les dates sont formatées en sécurité.
    $celebration = $celebration ?? [];
    $dateCert = function ($valeur) {
        if (empty($valeur)) {
            return '—';
        }
        try {
            return \Carbon\Carbon::parse($valeur)->format('d/m/Y');
        } catch (\Throwable $e) {
            return (string) $valeur;
        }
    };
    $nomCandidat = trim((string) ($celebration['nom'] ?? '')) ?: '—';
    $classe = trim((string) ($celebration['classe'] ?? '')) ?: '—';
    $lieu = trim((string) ($celebration['lieu'] ?? '')) ?: '—';
    $celebrant = trim((string) ($celebration['celebrant'] ?? '')) ?: '—';
@endphp
<!doctype html><html lang="fr"><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;color:#183c32;padding:35px;line-height:1.8}h1{text-align:center;margin:65px 0 40px}.ref{color:#666;font-size:12px}.box{border:2px solid #527a60;padding:35px}</style><body><div class="box"><p class="ref">Registre : {{ $celebration['reference'] ?? '—' }} — Version {{ $celebration['version'] ?? 1 }}</p>@if($ancienneVersion)<p><strong>VERSION ANTÉRIEURE REMPLACÉE — conservée pour historique</strong></p>@endif<h1>Certificat de {{ $type === 'bapteme' ? 'baptême' : 'première communion' }}</h1><p>Il est attesté que <strong>{{ $nomCandidat }}</strong>, de la classe <strong>{{ $classe }}</strong>, a reçu {{ $type === 'bapteme' ? 'le baptême' : 'la première communion' }} le <strong>{{ $dateCert($celebration['date'] ?? null) }}</strong> à <strong>{{ $lieu }}</strong>.</p><p>Célébrant : {{ $celebrant }}</p><p class="ref">Célébration confirmée dans le registre le {{ $dateCert($celebration['confirme_le'] ?? null) }}.<br>Dossier : {{ $acte->reference }}</p></div></body></html>