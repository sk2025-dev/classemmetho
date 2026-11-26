<?php

namespace App\Http\Controllers\MembreFamille;

use App\Http\Controllers\Controller;
use App\Models\Presence;
use App\Models\SpecialEvent;
use App\Models\Fonction;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PresencesController extends Controller
{
    public function index(): Response
    {
        $user = Auth::user();
        $user->loadMissing('classe.conducteur', 'fonction', 'fonctions');

        $isPresenceMarker = $this->isPresenceMarker($user);

        $historique = Presence::query()
            ->where('membre_famille_id', $user->id)
            ->with([
                'activite:id,title,type,day,time',
                'specialEvent:id,title,start_date,start_time',
            ])
            ->orderByDesc('marquee_le')
            ->orderByDesc('updated_at')
            ->limit(120)
            ->get()
            ->map(function (Presence $presence) {
                $dateSource = $presence->marquee_le
                    ?? $presence->updated_at
                    ?? $presence->created_at
                    ?? now();

                if ($presence->activite) {
                    $dateSource = $this->dateHeureDebut($presence->activite->day, $presence->activite->time);
                }

                if ($presence->specialEvent && $presence->specialEvent->start_date) {
                    $eventDate = Carbon::parse($presence->specialEvent->start_date);
                    $rawTime = trim((string) ($presence->specialEvent->start_time ?? ''));

                    if ($rawTime !== '') {
                        try {
                            $parsedTime = Carbon::parse($rawTime);
                            $eventDate->setTime(
                                $parsedTime->hour,
                                $parsedTime->minute,
                                $parsedTime->second,
                            );
                        } catch (\Throwable $e) {
                            // Keep date-only value when time format is not parseable.
                        }
                    }

                    $dateSource = $eventDate;
                }

                $d = Carbon::parse($dateSource);

                $activityLabel = $presence->specialEvent?->title
                    ?? $presence->activite?->title
                    ?? 'Activite';

                $activityType = $presence->specialEvent ? 'programme' : ($presence->activite?->type ?? null);

                return [
                    'id' => $presence->id,
                    'activite' => $activityLabel,
                    'type' => $activityType,
                    'date' => $d->locale('fr')->translatedFormat('d M'),
                    'mois' => (int) $d->month,
                    'statut' => $presence->statut ?? 'present',
                ];
            })
            ->values();

        $membre = [
            'prenom' => $user->prenom,
            'nom' => $user->nom,
            'classe' => $user->classe?->nom,
            'conducteur' => trim((string) (($user->classe?->conducteur?->prenom ?? '') . ' ' . ($user->classe?->conducteur?->nom ?? ''))),
            'initiales' => strtoupper(substr((string) $user->prenom, 0, 1) . substr((string) $user->nom, 0, 1)),
        ];

        $today    = Carbon::today();
        $classeId = $user->classe_id ?? $user->classe?->id;

        $activites = collect();

        if ($classeId) {
            $activites = SpecialEvent::where('class_id', $classeId)
                ->where('is_parish', false)
                ->orderBy('start_date', 'asc')
                ->get(['id', 'title', 'start_date', 'end_date', 'start_time', 'end_time', 'lieu'])
                ->map(function (SpecialEvent $e) use ($today) {
                    $start = $e->start_date;
                    $end   = $e->end_date ?? $start;

                    if ($start->gt($today)) {
                        $statut = 'a_venir';
                    } elseif ($end->lt($today)) {
                        $statut = 'passe';
                    } else {
                        $statut = 'en_cours';
                    }

                    return [
                        'id'         => $e->id,
                        'titre'      => $e->title,
                        'date_debut' => $start->locale('fr')->isoFormat('ddd D MMM YYYY'),
                        'date_fin'   => $e->end_date ? $end->locale('fr')->isoFormat('ddd D MMM YYYY') : null,
                        'heure'      => $e->start_time ? Carbon::parse($e->start_time)->format('H\hi') : null,
                        'lieu'       => $e->lieu,
                        'statut'     => $statut,
                    ];
                });
        }

        return Inertia::render('MembreFamille/Presences/Index', [
            'membre'           => $membre,
            'historique'       => $historique,
            'activites'        => $activites,
            'isPresenceMarker' => $isPresenceMarker,
        ]);
    }

    private function dateHeureDebut(string $day, string $time): string
    {
        $days = [
            'lundi' => 1,
            'mardi' => 2,
            'mercredi' => 3,
            'jeudi' => 4,
            'vendredi' => 5,
            'samedi' => 6,
            'dimanche' => 7,
        ];

        $normalizedDay = strtr(mb_strtolower(trim($day)), [
            'é' => 'e',
            'è' => 'e',
            'ê' => 'e',
            'à' => 'a',
            'ù' => 'u',
            'ç' => 'c',
        ]);

        $dayOfWeek = $days[$normalizedDay] ?? now()->dayOfWeekIso;
        $normalizedTime = str_replace('h', ':', trim($time));
        $today = Carbon::now();
        $date = $today->copy()->startOfWeek(Carbon::MONDAY)->addDays(max($dayOfWeek - 1, 0));

        if (preg_match('/^\d{1,2}:\d{2}$/', $normalizedTime)) {
            [$hour, $minute] = array_map('intval', explode(':', $normalizedTime));
            $date->setTime($hour, $minute, 0);
        }

        if ($date->lt($today->copy()->subDay())) {
            $date->addWeek();
        }

        return $date->toDateTimeString();
    }

    private function isPresenceMarker($user): bool
    {
        $fonctionNom = $this->normalizeLabel((string) ($user->fonction?->nom ?? ''));
        $normalizedMultiFonctions = $user->fonctions->map(function ($f) {
            return $this->normalizeLabel((string) $f->nom);
        })->toArray();

        return in_array($fonctionNom, ['marqueur de presence', 'marqueur presence'], true)
            || in_array('marqueur de presence', $normalizedMultiFonctions, true)
            || in_array('marqueur presence', $normalizedMultiFonctions, true);
    }

    private function normalizeLabel(string $value): string
    {
        $normalized = mb_strtolower(trim($value));

        return strtr($normalized, [
            'é' => 'e',
            'è' => 'e',
            'ê' => 'e',
            'ë' => 'e',
            'à' => 'a',
            'â' => 'a',
            'ù' => 'u',
            'û' => 'u',
            'î' => 'i',
            'ï' => 'i',
            'ô' => 'o',
            'ö' => 'o',
            'ç' => 'c',
        ]);
    }
}
