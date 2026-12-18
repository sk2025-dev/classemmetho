<?php

namespace App\Http\Controllers\Conducteur;

use App\Http\Controllers\Controller;
use App\Models\SpecialEvent;
use App\Models\Media;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use App\Models\Classe;
use App\Models\User;


class ProgrammesClasseController extends Controller
{
    /**
     * Afficher les evenements pour la classe du conducteur connecte
     */
    public function index()
    {
        $user = Auth::user();
        $classe = $user->classe;

        if (!$classe) {
            return redirect()->back()->with('error', 'Aucune classe associee a votre compte.');
        }

        $evenementsActuels = SpecialEvent::where('is_parish', false)
            ->where('class_id', $classe->id)
            ->where('start_date', '>=', now()->startOfDay())
            ->orderBy('start_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get()
            ->map(function ($event) {
                $event->date = $event->start_date;
                $event->time = $event->start_time;
                return $event;
            });

        $evenementsHistorique = SpecialEvent::where('is_parish', false)
            ->where('class_id', $classe->id)
            ->where('start_date', '<', now()->startOfDay())
            ->orderBy('start_date', 'desc')
            ->orderBy('start_time', 'desc')
            ->get()
            ->map(function ($event) {
                $event->date = $event->start_date;
                $event->time = $event->start_time;
                return $event;
            });

        $galleryMedia = Media::where('class_id', $classe->id)
            ->with('specialEvent')
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('Conducteur/Programmes', [
            'initialClassList' => $evenementsActuels,
            'initialClassHistory' => $evenementsHistorique,
            'currentClass' => $classe,
            'galleryMedia' => $galleryMedia,
        ]);
    }

    /**
     * Afficher tous les programmes de l'annee en cours
     */
    public function allProgrammes()
    {
        $user = Auth::user();
        $classe = $user->classe;

        if (!$classe) {
            return redirect()->back()->with('error', 'Aucune classe associee a votre compte.');
        }

        $allProgrammes = SpecialEvent::where('is_parish', false)
            ->where('class_id', $classe->id)
            ->orderBy('start_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get()
            ->map(function ($event) {
                $event->date = $event->start_date;
                $event->time = $event->start_time;
                return $event;
            });

        return Inertia::render('Conducteur/AllProgrammes', [
            'allProgrammes' => $allProgrammes,
            'currentClass' => $classe,
        ]);
    }

    /**
     * Afficher tout l'historique des programmes
     */
    public function historyProgrammes()
    {
        $user = Auth::user();
        $classe = $user->classe;

        if (!$classe) {
            return redirect()->back()->with('error', 'Aucune classe associee a votre compte.');
        }

        $historyProgrammes = SpecialEvent::where('is_parish', false)
            ->where('class_id', $classe->id)
            ->where('start_date', '<', now()->startOfDay())
            ->whereYear('start_date', now()->year)
            ->orderBy('start_date', 'desc')
            ->orderBy('start_time', 'desc')
            ->get()
            ->map(function ($event) {
                $event->date = $event->start_date;
                $event->time = $event->start_time;
                return $event;
            });

        $galleryMedia = Media::where('class_id', $classe->id)
            ->with('specialEvent')
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('Conducteur/HistoryProgrammes', [
            'historyProgrammes' => $historyProgrammes,
            'currentClass' => $classe,
            'galleryMedia' => $galleryMedia,
        ]);
    }

    /**
     * Recuperer l'historique des programmes avec filtres (API)
     */
    public function getHistoryProgrammes(Request $request)
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;

            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associee'
                ], 403);
            }

            $query = SpecialEvent::where('is_parish', false)
                ->where('class_id', $classe->id)
                ->where('start_date', '<', now()->startOfDay());

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhere('orateur', 'like', "%{$search}%")
                        ->orWhere('moderateur', 'like', "%{$search}%")
                        ->orWhere('lieu', 'like', "%{$search}%")
                        ->orWhere('famille_reception', 'like', "%{$search}%");
                });
            }

            if ($request->filled('year') && $request->year !== 'all') {
                $query->whereYear('start_date', $request->year);
            }

            if ($request->filled('month') && $request->month !== 'all') {
                $query->whereMonth('start_date', $request->month);
            }

            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy('start_date', $sortOrder)
                ->orderBy('start_time', $sortOrder);

            $perPage = $request->get('per_page', 6);
            $historyProgrammes = $query->paginate($perPage);

            $historyProgrammes->getCollection()->transform(function ($event) {
                $event->date = $event->start_date;
                $event->time = $event->start_time;
                return $event;
            });

            return response()->json([
                'success' => true,
                'data' => $historyProgrammes->items(),
                'pagination' => [
                    'current_page' => $historyProgrammes->currentPage(),
                    'last_page' => $historyProgrammes->lastPage(),
                    'per_page' => $historyProgrammes->perPage(),
                    'total' => $historyProgrammes->total(),
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Erreur recuperation historique filtre', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }

        /**
     * Recuperer les medias de la galerie avec filtres (API)
     */
    public function getGalleryMediaFiltered(Request $request)
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;

            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associee'
                ], 403);
            }

            $query = Media::where('class_id', $classe->id)
                ->with('specialEvent');

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            if ($request->filled('month')) {
                $monthNum = $this->getMonthNumber($request->month);
                if ($monthNum) {
                    $query->whereMonth('date', $monthNum);
                }
            }

            if ($request->filled('year')) {
                $query->whereYear('date', $request->year);
            }

            if ($request->filled('type') && $request->type !== 'all') {
                $query->where('type', $request->type);
            }

            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy('date', $sortOrder);

            $perPage = $request->get('per_page', 12);
            $medias = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $medias->items(),
                'pagination' => [
                    'current_page' => $medias->currentPage(),
                    'last_page' => $medias->lastPage(),
                    'per_page' => $medias->perPage(),
                    'total' => $medias->total(),
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur recuperation galerie filtree', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generer le QR code d'un programme.
     */
    public function qrCode(int $id)
    {
        $user = Auth::user();
        $classe = $user->classe;

        if (!$classe) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune classe associee a votre compte.'
            ], 403);
        }

        $event = SpecialEvent::where('id', $id)
            ->where('class_id', $classe->id)
            ->where('is_parish', false)
            ->first();

        if (!$event) {
            return response()->json([
                'success' => false,
                'message' => 'Programme introuvable.'
            ], 404);
        }

        $window = $this->resolveQrWindow($event);
        if (!$window['is_open']) {
            return response()->json([
                'success' => false,
                'message' => $window['message'],
            ], 422);
        }

        $token = $event->ensureQrToken();
        $scanUrl = url('/presence/' . $token);

        $writer = new PngWriter();
        $result = $writer->write(
            new QrCode(
                data: $scanUrl,
                size: 360,
                margin: 12
            )
        );

        return response()->json([
            'success' => true,
            'token' => $token,
            'scan_url' => $scanUrl,
            'qr_code' => $result->getDataUri(),
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'date' => $event->date,
                'time' => $event->time,
            ],
        ]);
    }

    /**
     * Exporter une fiche PDF imprimable avec QR.
     */
    public function qrSheetPdf(int $id)
    {
        $user = Auth::user();
        $classe = $user->classe;

        if (!$classe) {
            return redirect()->back()->with('error', 'Aucune classe associee a votre compte.');
        }

        $event = SpecialEvent::where('id', $id)
            ->where('class_id', $classe->id)
            ->where('is_parish', false)
            ->first();

        if (!$event) {
            return redirect()->back()->with('error', 'Programme introuvable.');
        }

        $window = $this->resolveQrWindow($event);
        if (!$window['is_open']) {
            return redirect()->back()->with('error', $window['message']);
        }

        $token = $event->ensureQrToken();
        $scanUrl = url('/presence/' . $token);

        $writer = new PngWriter();
        $result = $writer->write(
            new QrCode(
                data: $scanUrl,
                size: 420,
                margin: 12
            )
        );

        // Date au format français (dd/mm/yyyy) : aucun format technique sur la fiche imprimée.
        try {
            $dateEvenementFrancaise = Carbon::parse((string) $event->date)->format('d/m/Y');
        } catch (\Throwable) {
            $dateEvenementFrancaise = (string) $event->date;
        }

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>
            body{font-family:DejaVu Sans,sans-serif;padding:30px;color:#111827}
            .box{border:2px solid #e5e7eb;border-radius:16px;padding:24px;text-align:center}
            h1{font-size:22px;margin:0 0 8px}
            .meta{margin:6px 0;font-size:14px;color:#374151}
            .qr{margin:20px 0}
            .url{font-size:12px;color:#6b7280;word-break:break-all}
        </style></head><body>
            <div class="box">
                <h1>Fiche QR - Programme</h1>
                <div class="meta"><strong>Titre :</strong> '.e($event->title).'</div>
                <div class="meta"><strong>Date :</strong> '.e($dateEvenementFrancaise).'</div>
                <div class="meta"><strong>Heure :</strong> '.e((string) $event->time).'</div>
                <div class="meta"><strong>Lieu :</strong> '.e((string) $event->lieu).'</div>
                <div class="qr"><img src="'.$result->getDataUri().'" width="280" height="280" /></div>
                <div class="url">'.$scanUrl.'</div>
            </div>
        </body></html>';

        $pdf = Pdf::loadHTML($html)->setPaper('a4');

        return $pdf->stream('fiche-qr-programme-' . $event->id . '.pdf');
    }

    /**
     * Convertir le nom du mois en numero
     */
    private function getMonthNumber($monthName)
    {
        $months = [
            'Janvier' => 1, 'Février' => 2, 'Mars' => 3, 'Avril' => 4,
            'Mai' => 5, 'Juin' => 6, 'Juillet' => 7, 'Août' => 8,
            'Septembre' => 9, 'Octobre' => 10, 'Novembre' => 11, 'Décembre' => 12
        ];
        
        return $months[$monthName] ?? null;
    }
    
    /**
     * Afficher une page de previsualisation QR imprimable.
     */
    public function qrPreview(int $id)
    {
        $user = Auth::user();
        $classe = $user->classe;

        if (!$classe) {
            return redirect()->back()->with('error', 'Aucune classe associee a votre compte.');
        }

        $event = SpecialEvent::where('id', $id)
            ->where('class_id', $classe->id)
            ->where('is_parish', false)
            ->first();

        if (!$event) {
            return redirect()->back()->with('error', 'Programme introuvable.');
        }

        $window = $this->resolveQrWindow($event);
        if (!$window['is_open']) {
            return redirect()->back()->with('error', $window['message']);
        }

        $token = $event->ensureQrToken();
        $scanUrl = url('/presence/' . $token);

        $writer = new PngWriter();
        $result = $writer->write(
            new QrCode(
                data: $scanUrl,
                size: 460,
                margin: 14
            )
        );

        return Inertia::render('Conducteur/QrPreview', [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'date' => $event->date,
                'time' => $event->time,
            ],
            'scanUrl' => $scanUrl,
            'qrCode' => $result->getDataUri(),
        ]);
    }

    /**
     * Retourner les données QR en JSON pour la modale frontend.
     */
    public function qrData(int $id): \Illuminate\Http\JsonResponse
    {
        $user = Auth::user();
        $classe = $user->classe;

        if (!$classe) {
            return response()->json(['error' => 'Aucune classe associée.'], 403);
        }

        $event = SpecialEvent::where('id', $id)
            ->where('class_id', $classe->id)
            ->where('is_parish', false)
            ->first();

        if (!$event) {
            return response()->json(['error' => 'Programme introuvable.'], 404);
        }

        $window = $this->resolveQrWindow($event);
        if (!$window['is_open']) {
            return response()->json(['error' => $window['message']], 403);
        }

        $token = $event->ensureQrToken();
        $scanUrl = url('/presence/' . $token);

        $writer = new \Endroid\QrCode\Writer\PngWriter();
        $result = $writer->write(
            new \Endroid\QrCode\QrCode(
                data: $scanUrl,
                size: 320,
                margin: 12
            )
        );

        return response()->json([
            'event' => [
                'id'    => $event->id,
                'title' => $event->title,
                'date'  => $event->date,
                'time'  => $event->time,
            ],
            'scanUrl' => $scanUrl,
            'qrCode'  => $result->getDataUri(),
        ]);
    }

    private function resolveQrWindow(SpecialEvent $event): array
    {
        $startAt = Carbon::parse($event->date);
        if (!empty($event->time)) {
            $startTime = Carbon::parse($event->time);
            $startAt->setTime($startTime->hour, $startTime->minute, $startTime->second);
        } else {
            $startAt->setTime(0, 0, 0);
        }

        $endAt = Carbon::parse($event->date);
        if (!empty($event->end_time)) {
            $endTime = Carbon::parse($event->end_time);
            $endAt->setTime($endTime->hour, $endTime->minute, $endTime->second);
        } else {
            $endAt->setTime(23, 59, 59);
        }

        $openingAt = $startAt->copy()->subDays(2);

        if (now()->lt($openingAt)) {
            return [
                'is_open' => false,
                'message' => 'Le QR code sera activé deux jours avant la date de l\'activité.',
            ];
        }

        if (now()->greaterThanOrEqualTo($endAt)) {
            return [
                'is_open' => false,
                'message' => 'Cette activité est passée. Le scan n\'est plus disponible.',
            ];
        }

        return [
            'is_open' => true,
            'message' => null,
        ];
    }

    /**
     * Créer un événement (un seul)
     * Créer un événement (un seul) - AVEC RESTRICTION D'ANNÉE
     */
    public function storeEvent(Request $request)
    {
        try {
            $user = Auth::user();
            
            $classe = $user->classe;
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée à votre compte.'
                ], 403);
            }
            
            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'start_date' => 'required|date',
                'end_date' => 'nullable|date|after_or_equal:start_date',
                'start_time' => 'nullable|date_format:H:i',
                'end_time' => 'nullable|date_format:H:i',
                'orateur' => 'nullable|string|max:255',
                'moderateur' => 'nullable|string|max:255',
                'famille_reception' => 'nullable|string|max:255',
                'lieu' => 'nullable|string|max:500',
            ], [], [
                // Validation personnalisée pour la cohérence des heures sur une même journée
                'end_time' => function ($attribute, $value, $fail) use ($request) {
                    $startDate = $request->input('start_date');
                    $endDate = $request->input('end_date') ?? $startDate;
                    $startTime = $request->input('start_time');


                    // Si même date (ou pas de date de fin = même jour) et les deux heures sont fournies
                    if ($startDate === $endDate && $value && $startTime) {
                        if ($value < $startTime) {
                            $fail('Pour un événement d\'une seule journée, l\'heure de fin ne peut pas être antérieure à l\'heure de début.');
                        }
                    }
                },
            ]);
            
            $currentYear = now()->year;
            $activityYear = date('Y', strtotime($validated['start_date']));
            
            // Vérification de l'année
            if ($activityYear < $currentYear) {
                return response()->json([
                    'success' => false,
                    'message' => "Vérifiez l'année de l'activité que vous essayez de créer. L'année {$activityYear} est antérieure à l'année en cours ({$currentYear})."
                ], 422);
            }
            
            $event = SpecialEvent::create([
                'title' => $validated['title'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'] ?? null,
                'start_time' => $validated['start_time'] ?? null,
                'end_time' => $validated['end_time'] ?? null,
                'orateur' => $validated['orateur'] ?? null,
                'moderateur' => $validated['moderateur'] ?? null,
                'famille_reception' => $validated['famille_reception'] ?? null,
                'lieu' => $validated['lieu'] ?? null,
                'class_id' => $classe->id,
                'created_by' => $user->id,
                'is_parish' => false,
            ]);
            
            // Ajouter les champs compatibles pour le frontend
            $eventArray = $event->toArray();
            $eventArray['date'] = $event->start_date;
            $eventArray['time'] = $event->start_time;
            
            Log::info('Événement créé avec succès', [
                'event_id' => $event->id,
                'user_id' => $user->id
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Événement créé avec succès',
                'event' => $eventArray
            ]);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la création', [
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Créer plusieurs événements en une seule requête - AVEC RESTRICTION D'ANNÉE
     */
    public function storeMultipleEvents(Request $request)
    {
        try {
            $user = Auth::user();
            
            $classe = $user->classe;
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée à votre compte.'
                ], 403);
            }
            
            $validated = $request->validate([
                'activities' => 'required|array|min:1',
                'activities.*.title' => 'required|string|max:255',
                'activities.*.start_date' => 'required|date',
                'activities.*.end_date' => 'nullable|date|after_or_equal:activities.*.start_date',
                'activities.*.start_time' => 'nullable|date_format:H:i',
                'activities.*.end_time' => 'nullable|date_format:H:i',
                'activities.*.orateur' => 'nullable|string|max:255',
                'activities.*.moderateur' => 'nullable|string|max:255',
                'activities.*.famille_reception' => 'nullable|string|max:255',
                'activities.*.lieu' => 'nullable|string|max:500',
            ], [], [
                // Validation personnalisée pour la cohérence des heures sur une même journée
                'activities.*.end_time' => function ($attribute, $value, $fail) use ($request) {
                    $activityIndex = (int) explode('.', $attribute)[1];
                    $activity = $request->input("activities.{$activityIndex}");

                    if ($activity) {
                        $startDate = $activity['start_date'] ?? null;
                        $endDate = $activity['end_date'] ?? $startDate;
                        $startTime = $activity['start_time'] ?? null;

                        // Si même date (ou pas de date de fin = même jour) et les deux heures sont fournies
                        if ($startDate && $startDate === $endDate && $value && $startTime) {
                            if ($value < $startTime) {
                                $fail("Pour l'activité « {$activity['title']} » (d'une seule journée), l'heure de fin ne peut pas être antérieure à l'heure de début.");
                            }
                        }
                    }
                },
            ]);

            $activities = $validated['activities'];
            $currentYear = now()->year;

            // Vérification des années des activités
            $invalidYearActivities = [];
            $validActivities = [];

            foreach ($activities as $index => $activity) {
                $activityYear = date('Y', strtotime($activity['start_date']));

                if ($activityYear < $currentYear) {
                    $invalidYearActivities[] = [
                        'index' => $index + 1,
                        'title' => $activity['title'],
                        'year' => $activityYear
                    ];
                } else {
                    $validActivities[] = $activity;
                }
            }
            
            // Si des activités ont une année invalide, retourner une erreur
            if (count($invalidYearActivities) > 0) {
                $errorMessage = "Vérifiez l'année de l'activité que vous essayez de créer. ";
                $errorMessage .= "Les activités suivantes ont une année antérieure à {$currentYear} : ";
                
                $activityNames = array_map(function($item) {
                    return "{$item['title']} ({$item['year']})";
                }, $invalidYearActivities);
                
                $errorMessage .= implode(', ', $activityNames);
                
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'invalid_activities' => $invalidYearActivities,
                    'current_year' => $currentYear
                ], 422);
            }
            
            // Si aucune activité valide, retourner une erreur
            if (count($validActivities) === 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Aucune activité valide. Toutes les activités ont une année antérieure à {$currentYear}."
                ], 422);
            }
            
            $createdEvents = [];
            $createdCount = 0;
            $errors = [];
            $pastDates = [];
            
            Log::info('Début création multiple', [
                'user_id' => $user->id,
                'total' => count($validActivities)
            ]);
            
            DB::beginTransaction();
            
            try {
                foreach ($validActivities as $index => $activity) {
                    // Vérifier si la date est dans le passé (mais même année ou future)
                    $eventDateTime = $activity['start_date'] . ' ' . ($activity['start_time'] ?? '00:00');
                    $isPast = $eventDateTime < now()->format('Y-m-d H:i');
                    
                    // Créer l'événement
                    $event = SpecialEvent::create([
                        'title' => $activity['title'],
                        'start_date' => $activity['start_date'],
                        'end_date' => $activity['end_date'] ?? null,
                        'start_time' => $activity['start_time'] ?? null,
                        'end_time' => $activity['end_time'] ?? null,
                        'orateur' => $activity['orateur'] ?? null,
                        'moderateur' => $activity['moderateur'] ?? null,
                        'famille_reception' => $activity['famille_reception'] ?? null,
                        'lieu' => $activity['lieu'] ?? null,
                        'class_id' => $classe->id,
                        'created_by' => $user->id,
                        'is_parish' => false,
                    ]);
                    
                    // Ajouter les champs compatibles pour le frontend
                    $eventArray = $event->toArray();
                    $eventArray['date'] = $event->start_date;
                    $eventArray['time'] = $event->start_time;
                    $createdEvents[] = $eventArray;
                    $createdCount++;
                    
                    if ($isPast) {
                        $pastDates[] = "Activité " . ($index + 1) . " (" . $activity['title'] . "): Date dans le passé (" . $activity['start_date'] . ")";
                    }
                }
                
                DB::commit();
                
                $message = "{$createdCount} événement(s) créé(s) avec succès.";
                if (count($pastDates) > 0) {
                    $message .= " Attention: " . count($pastDates) . " événement(s) ont des dates passées mais dans l'année en cours.";
                }
                
                return response()->json([
                    'success' => true,
                    'created_count' => $createdCount,
                    'message' => $message,
                    'events' => $createdEvents,
                    'past_dates' => $pastDates,
                    'errors' => $errors
                ]);
                
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur création multiple', [
                'error' => $e->getMessage()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Mettre à jour un événement - VERSION ULTRA COMPATIBLE
     */
    public function updateEvent(Request $request, $id)
    {
        try {
            $user = Auth::user();
            
            $classe = $user->classe;
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée'
                ], 403);
            }
            
            $event = SpecialEvent::where('id', $id)
                ->where('class_id', $classe->id)
                ->first();
            
            if (!$event) {
                return response()->json([
                    'success' => false,
                    'message' => 'Événement non trouvé'
                ], 404);
            }
            
            if ($event->created_by !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Vous ne pouvez modifier que vos propres événements'
                ], 403);
            }

            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'start_date' => 'nullable|date',
                'end_date' => 'nullable|date',
                'start_time' => 'nullable|date_format:H:i',
                'end_time' => 'nullable|date_format:H:i',
                'orateur' => 'nullable|string|max:255',
                'moderateur' => 'nullable|string|max:255',
                'famille_reception' => 'nullable|string|max:255',
                'lieu' => 'nullable|string|max:500',
            ], [], [
                // Validation personnalisée pour la cohérence des heures sur une même journée
                'end_time' => function ($attribute, $value, $fail) use ($request, $event) {
                    $startDate = $request->input('start_date') ?? $event->start_date?->format('Y-m-d');
                    $endDate = $request->input('end_date') ?? $event->end_date?->format('Y-m-d') ?? $startDate;
                    $startTime = $request->input('start_time') ?? ($event->start_time ? $event->start_time->format('H:i') : null);

                    // Si même date (ou pas de date de fin = même jour) et les deux heures sont fournies
                    if ($startDate && $startDate === $endDate && $value && $startTime) {
                        if ($value < $startTime) {
                            $fail('Pour un événement d\'une seule journée, l\'heure de fin ne peut pas être antérieure à l\'heure de début.');
                        }
                    }
                },
            ]);

            // Récupérer TOUTES les données
            $data = $request->all();
            
            // Log détaillé
            Log::info('UPDATE EVENT - RAW DATA:', $data);
            
            // Construction des données de mise à jour en acceptant TOUS les formats
            $updateData = [];
            
            // Titre
            if (isset($data['title'])) {
                $updateData['title'] = $data['title'];
            }
            
            // Date de début - accepte 'start_date' ou 'date'
            if (isset($data['start_date'])) {
                $updateData['start_date'] = $data['start_date'];
            } elseif (isset($data['date'])) {
                $updateData['start_date'] = $data['date'];
            }
            
            // Date de fin
            if (isset($data['end_date'])) {
                $updateData['end_date'] = $data['end_date'];
            }
            
            // Heure de début - accepte 'start_time' ou 'time'
            if (isset($data['start_time'])) {
                $updateData['start_time'] = $data['start_time'];
            } elseif (isset($data['time'])) {
                $updateData['start_time'] = $data['time'];
            }
            
            // Heure de fin
            if (isset($data['end_time'])) {
                $updateData['end_time'] = $data['end_time'];
            }
            
            // Autres champs
            $otherFields = ['orateur', 'moderateur', 'famille_reception', 'lieu'];
            foreach ($otherFields as $field) {
                if (isset($data[$field])) {
                    $updateData[$field] = $data[$field];
                }
            }
            
            // Validation basique
            if (empty($updateData['title'])) {
                Log::warning('UPDATE EVENT - Titre manquant');
                return response()->json([
                    'success' => false,
                    'message' => 'Le titre est requis'
                ], 422);
            }
            
            if (empty($updateData['start_date'])) {
                Log::warning('UPDATE EVENT - Date de début manquante');
                return response()->json([
                    'success' => false,
                    'message' => 'La date de début est requise'
                ], 422);
            }
            
            // Vérification date de fin
            if (!empty($updateData['end_date']) && $updateData['end_date'] < $updateData['start_date']) {
                Log::warning('UPDATE EVENT - Date de fin antérieure', [
                    'start_date' => $updateData['start_date'],
                    'end_date' => $updateData['end_date']
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'La date de fin ne peut pas être antérieure à la date de début'
                ], 422);
            }
            
            Log::info('UPDATE EVENT - UPDATE DATA:', $updateData);
            
            // Mise à jour
            $event->update($updateData);
            $event->refresh();
            
            // Format de retour
            $eventArray = $event->toArray();
            $eventArray['date'] = $event->start_date;
            $eventArray['time'] = $event->start_time;
            
            Log::info('Événement modifié avec succès', [
                'event_id' => $event->id,
                'user_id' => $user->id
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Événement modifié avec succès',
                'event' => $eventArray
            ]);
            
        } catch (\Exception $e) {
            Log::error('Erreur modification', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'event_id' => $id,
                'request_data' => $request->all()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Importer plusieurs événements - AVEC RESTRICTION D'ANNÉE
     */
    public function importEvents(Request $request)
    {
        try {
            $user = Auth::user();
            
            $classe = $user->classe;
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée'
                ], 403);
            }
            
            $validated = $request->validate([
                'events' => 'required|array',
                'events.*.title' => 'required|string|max:255',
                'events.*.start_date' => 'required|date',
                'events.*.end_date' => 'nullable|date',
                'events.*.start_time' => 'nullable|date_format:H:i',
                'events.*.end_time' => 'nullable|date_format:H:i',
                'events.*.orateur' => 'nullable|string|max:255',
                'events.*.moderateur' => 'nullable|string|max:255',
                'events.*.famille_reception' => 'nullable|string|max:255',
                'events.*.lieu' => 'nullable|string|max:500',
            ], [], [
                // Validation personnalisée pour la cohérence des heures sur une même journée
                'events.*.end_time' => function ($attribute, $value, $fail) use ($request) {
                    $eventIndex = (int) explode('.', $attribute)[1];
                    $event = $request->input("events.{$eventIndex}");

                    if ($event) {
                        $startDate = $event['start_date'] ?? null;
                        $endDate = $event['end_date'] ?? $startDate;
                        $startTime = $event['start_time'] ?? null;

                        // Si même date (ou pas de date de fin = même jour) et les deux heures sont fournies
                        if ($startDate && $startDate === $endDate && $value && $startTime) {
                            if ($value < $startTime) {
                                $fail("Pour l'événement « {$event['title']} » (d'une seule journée), l'heure de fin ne peut pas être antérieure à l'heure de début.");
                            }
                        }
                    }
                },
            ]);

            $events = $validated['events'];
            $currentYear = now()->year;

            // Vérification des années des événements
            $invalidYearEvents = [];
            $validEvents = [];
            
            foreach ($events as $index => $eventData) {
                $eventYear = date('Y', strtotime($eventData['start_date']));
                
                if ($eventYear < $currentYear) {
                    $invalidYearEvents[] = [
                        'line' => $index + 2,
                        'title' => $eventData['title'],
                        'year' => $eventYear
                    ];
                } else {
                    $validEvents[] = $eventData;
                }
            }
            
            // Si des événements ont une année invalide, retourner une erreur
            if (count($invalidYearEvents) > 0) {
                $errorMessage = "Vérifiez l'année des activités que vous essayez d'importer. ";
                $errorMessage .= "Les activités suivantes ont une année antérieure à {$currentYear} : ";
                
                $eventNames = array_map(function($item) {
                    return "Ligne {$item['line']}: {$item['title']} ({$item['year']})";
                }, $invalidYearEvents);
                
                $errorMessage .= implode(', ', $eventNames);
                
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage,
                    'invalid_events' => $invalidYearEvents,
                    'current_year' => $currentYear
                ], 422);
            }
            
            // Si aucun événement valide, retourner une erreur
            if (count($validEvents) === 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Aucune activité valide. Toutes les activités ont une année antérieure à {$currentYear}."
                ], 422);
            }
            
            $importedEvents = [];
            $importedCount = 0;
            $errors = [];
            $pastDates = [];
            
            DB::beginTransaction();
            
            try {
                foreach ($validEvents as $index => $eventData) {
                    // Vérifier si la date est dans le passé (mais même année ou future)
                    $eventDateTime = $eventData['start_date'] . ' ' . ($eventData['start_time'] ?? '00:00');
                    $isPast = $eventDateTime < now()->format('Y-m-d H:i');
                    
                    // Créer l'événement
                    $event = SpecialEvent::create([
                        'title' => $eventData['title'],
                        'start_date' => $eventData['start_date'],
                        'end_date' => $eventData['end_date'] ?? null,
                        'start_time' => $eventData['start_time'] ?? null,
                        'end_time' => $eventData['end_time'] ?? null,
                        'orateur' => $eventData['orateur'] ?? null,
                        'moderateur' => $eventData['moderateur'] ?? null,
                        'famille_reception' => $eventData['famille_reception'] ?? null,
                        'lieu' => $eventData['lieu'] ?? null,
                        'class_id' => $classe->id,
                        'created_by' => $user->id,
                        'is_parish' => false,
                    ]);
                    
                    // Ajouter les champs compatibles pour le frontend
                    $eventArray = $event->toArray();
                    $eventArray['date'] = $event->start_date;
                    $eventArray['time'] = $event->start_time;
                    $importedEvents[] = $eventArray;
                    $importedCount++;
                    
                    if ($isPast) {
                        $pastDates[] = "Ligne " . ($index + 2) . ": Date dans le passé (" . $eventData['start_date'] . ")";
                    }
                }
                
                DB::commit();
                
                $message = "{$importedCount} événement(s) importé(s) avec succès.";
                if (count($pastDates) > 0) {
                    $message .= " Attention: " . count($pastDates) . " événement(s) ont des dates passées mais dans l'année en cours.";
                }
                
                return response()->json([
                    'success' => true,
                    'imported_count' => $importedCount,
                    'message' => $message,
                    'events' => $importedEvents,
                    'past_dates' => $pastDates,
                    'errors' => $errors
                ]);
                
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur import', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Télécharge un modèle Excel vierge (avec un exemple) à remplir pour l'import de masse.
     */
    public function downloadImportTemplate()
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Programmes');

        $headers = [
            'Titre', 'Date début (AAAA-MM-JJ)', 'Date fin (AAAA-MM-JJ)',
            'Heure début (HH:MM)', 'Heure fin (HH:MM)', 'Orateur',
            'Modérateur', 'Famille de réception', 'Lieu',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);
        $sheet->getStyle('A1:I1')->getFont()->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A1:I1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('4F46E5');

        $sheet->fromArray([
            'Étude biblique',
            now()->addDays(7)->format('Y-m-d'),
            '',
            '18:30',
            '',
            'Fr. Jean',
            'Fr. Paul',
            'Famille Dupont',
            'Salle 101',
        ], null, 'A2');

        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'modele_import_programmes.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * En-têtes acceptées (normalisées) => clé de champ SpecialEvent.
     */
    private const IMPORT_HEADER_ALIASES = [
        'titre' => 'title',
        'title' => 'title',
        'date_debut' => 'start_date',
        'date_de_debut' => 'start_date',
        'start_date' => 'start_date',
        'date_fin' => 'end_date',
        'date_de_fin' => 'end_date',
        'end_date' => 'end_date',
        'heure_debut' => 'start_time',
        'heure_de_debut' => 'start_time',
        'start_time' => 'start_time',
        'heure_fin' => 'end_time',
        'heure_de_fin' => 'end_time',
        'end_time' => 'end_time',
        'orateur' => 'orateur',
        'moderateur' => 'moderateur',
        'famille_de_reception' => 'famille_reception',
        'famille_reception' => 'famille_reception',
        'lieu' => 'lieu',
    ];

    /**
     * Import de masse de programmes depuis un fichier Excel rempli à partir du modèle.
     * Chaque ligne valide crée un nouveau programme ; les lignes invalides sont ignorées
     * (comptabilisées) sans bloquer le reste de l'import. N'affecte jamais les programmes existants.
     */
    public function importExcelFile(Request $request)
    {
        $user = Auth::user();
        $classe = $user->classe;
        if (!$classe) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune classe associée à votre compte.',
            ], 403);
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls',
        ]);

        $filePath = $request->file('file')->store('temp_excel');
        $fullPath = storage_path('app/private/' . $filePath);

        if (!file_exists($fullPath)) {
            return response()->json([
                'success' => false,
                'message' => "Le fichier n'a pas pu être sauvegardé.",
            ], 400);
        }

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($fullPath);
            $worksheet = $spreadsheet->getActiveSheet();
            $highestRow = $worksheet->getHighestDataRow();

            // En-têtes (ligne 1) => colonne => clé de champ
            $columnMap = [];
            foreach ($worksheet->getRowIterator(1, 1) as $row) {
                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(false);
                foreach ($cellIterator as $cell) {
                    $raw = $cell->getValue();
                    if ($raw === null || $raw === '') {
                        continue;
                    }
                    $key = $this->normalizeImportHeader((string) $raw);
                    if (isset(self::IMPORT_HEADER_ALIASES[$key])) {
                        $columnMap[$cell->getColumn()] = self::IMPORT_HEADER_ALIASES[$key];
                    }
                }
            }

            if (!in_array('title', $columnMap, true) || !in_array('start_date', $columnMap, true)) {
                Storage::delete($filePath);

                return response()->json([
                    'success' => false,
                    'message' => "Le fichier ne contient pas les colonnes obligatoires (Titre, Date début). Téléchargez le modèle pour vérifier le format attendu.",
                ], 400);
            }

            $currentYear = now()->year;
            $created = 0;
            $skipped = [];
            $importedEvents = [];

            for ($rowIndex = 2; $rowIndex <= $highestRow; $rowIndex++) {
                $rowData = [];
                $isEmpty = true;

                foreach ($columnMap as $col => $field) {
                    $cell = $worksheet->getCell($col . $rowIndex);
                    $value = $cell->getValue();
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $isEmpty = false;

                    if (in_array($field, ['start_date', 'end_date'], true)) {
                        $rowData[$field] = $this->parseImportDateCell($cell);
                    } elseif (in_array($field, ['start_time', 'end_time'], true)) {
                        $rowData[$field] = $this->parseImportTimeCell($cell);
                    } else {
                        $rowData[$field] = $this->toUtf8Value(trim((string) $value));
                    }
                }

                if ($isEmpty) {
                    continue;
                }

                $title = trim((string) ($rowData['title'] ?? ''));
                $startDate = $rowData['start_date'] ?? null;

                if ($title === '' || !$startDate) {
                    $skipped[] = "Ligne {$rowIndex}: titre ou date de début manquant/invalide.";
                    continue;
                }

                // Contrairement à la création manuelle, l'import Excel accepte les années passées
                // (archivage d'un historique de programmes) ; seules les dates manifestement
                // corrompues (typo sur l'année, ex: "202" au lieu de "2026") sont rejetées.
                $activityYear = (int) date('Y', strtotime($startDate));
                if ($activityYear < 2000 || $activityYear > $currentYear + 1) {
                    $skipped[] = "Ligne {$rowIndex}: date de début invalide ({$startDate}, année {$activityYear}).";
                    continue;
                }

                if (!empty($rowData['end_date']) && $rowData['end_date'] < $startDate) {
                    unset($rowData['end_date']);
                }

                // Validation de la cohérence des heures sur une même journée
                $endDate = $rowData['end_date'] ?? $startDate;
                $startTime = $rowData['start_time'] ?? null;
                $endTime = $rowData['end_time'] ?? null;

                if ($startDate === $endDate && $endTime && $startTime) {
                    if ($endTime < $startTime) {
                        $skipped[] = "Ligne {$rowIndex} (« {$title} »): pour un événement d'une seule journée, l'heure de fin ne peut pas être antérieure à l'heure de début.";
                        continue;
                    }
                }

                $event = SpecialEvent::create([
                    'title' => mb_substr($title, 0, 255),
                    'start_date' => $startDate,
                    'end_date' => $rowData['end_date'] ?? null,
                    'start_time' => $rowData['start_time'] ?? null,
                    'end_time' => $rowData['end_time'] ?? null,
                    'orateur' => isset($rowData['orateur']) ? mb_substr($rowData['orateur'], 0, 255) : null,
                    'moderateur' => isset($rowData['moderateur']) ? mb_substr($rowData['moderateur'], 0, 255) : null,
                    'famille_reception' => isset($rowData['famille_reception']) ? mb_substr($rowData['famille_reception'], 0, 255) : null,
                    'lieu' => isset($rowData['lieu']) ? mb_substr($rowData['lieu'], 0, 500) : null,
                    'class_id' => $classe->id,
                    'created_by' => $user->id,
                    'is_parish' => false,
                ]);

                $eventArray = $event->toArray();
                $eventArray['date'] = $event->start_date;
                $eventArray['time'] = $event->start_time;
                $importedEvents[] = $eventArray;
                $created++;
            }

            Storage::delete($filePath);

            if ($created === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun programme valide trouvé dans le fichier.',
                    'errors' => $skipped,
                ], 422);
            }

            $message = "{$created} programme(s) importé(s) avec succès.";
            if (count($skipped) > 0) {
                $message .= ' ' . count($skipped) . ' ligne(s) ignorée(s) (voir détail).';
            }

            return response()->json([
                'success' => true,
                'imported_count' => $created,
                'message' => $message,
                'events' => $importedEvents,
                'errors' => $skipped,
            ]);
        } catch (\Throwable $e) {
            Storage::delete($filePath);
            Log::error('Erreur import Excel programmes', [
                'error' => $e->getMessage(),
                'user_id' => $user->id,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la lecture du fichier: ' . $e->getMessage(),
            ], 400);
        }
    }

    private function normalizeImportHeader(string $header): string
    {
        // Retire les indications de format entre parenthèses (ex: "Date début (AAAA-MM-JJ)")
        // pour ne comparer que le libellé de la colonne.
        $header = trim((string) preg_replace('/\([^)]*\)/', '', $header));

        $translit = strtr($header, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'e', 'È' => 'e',
            'à' => 'a', 'â' => 'a', 'À' => 'a',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o',
            'û' => 'u', 'ù' => 'u',
            'ç' => 'c',
        ]);
        $translit = strtolower($translit);
        $translit = preg_replace('/[^a-z0-9]+/', '_', $translit);

        return trim($translit, '_');
    }

    private function parseImportDateCell($cell): ?string
    {
        $value = $cell->getValue();
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value) && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
            try {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('Y-m-d');
            } catch (\Exception $e) {
                return null;
            }
        }

        return $this->parseFlexibleDateString((string) $value);
    }

    /**
     * Convertit une date saisie sous n'importe quel format courant (JJ/MM/AAAA, JJ-MM-AAAA,
     * AAAA-MM-JJ, avec points ou espaces comme séparateurs, etc.) vers le format Y-m-d attendu
     * par la base de données. Le format jour/mois/année (français) est prioritaire en cas d'ambiguïté.
     */
    private function parseFlexibleDateString(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        // Normalise les séparateurs (/, ., espace) vers "-" pour tester un format unique.
        $normalized = preg_replace('/[.\/\s]+/', '-', $raw);

        // Du plus probable (jour-mois-année, convention française) au moins probable.
        $formats = ['d-m-Y', 'j-n-Y', 'Y-m-d', 'd-m-y'];
        foreach ($formats as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $normalized);
            if ($date instanceof \DateTime) {
                $errors = \DateTime::getLastErrors();
                if (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
                    return $date->format('Y-m-d');
                }
            }
        }

        // Dernier recours : laisser PHP deviner (dates textuelles, ISO 8601 avec heure, etc.).
        $ts = strtotime($raw);

        return $ts ? date('Y-m-d', $ts) : null;
    }

    private function parseImportTimeCell($cell): ?string
    {
        $value = $cell->getValue();
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value) && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
            try {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('H:i');
            } catch (\Exception $e) {
                return null;
            }
        }
        $str = strtolower(str_replace(['h', '.'], ':', trim((string) $value)));
        if (preg_match('/^(\d{1,2}):(\d{2})/', $str, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        return null;
    }

    private function toUtf8Value(string $value): string
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            if ($converted !== false) {
                return $converted;
            }
        }

        return $value;
    }

    /**
     * Met à jour le statut de réalisation d'un programme (planifiée, réalisée,
     * reportée, annulée), y compris pour une activité passée.
     */
    public function updateStatutRealisation(Request $request, $id)
    {
        $user = Auth::user();
        $classe = $user->classe;

        if (!$classe) {
            return response()->json(['success' => false, 'message' => 'Aucune classe associée à votre compte.'], 403);
        }

        $event = SpecialEvent::where('is_parish', false)
            ->where('class_id', $classe->id)
            ->find($id);

        if (!$event) {
            return response()->json(['success' => false, 'message' => 'Programme introuvable ou non autorisé.'], 404);
        }

        $validated = $request->validate([
            'statut_realisation' => 'required|in:planifiee,realisee,reportee,annulee',
        ]);

        $event->update(['statut_realisation' => $validated['statut_realisation']]);

        return response()->json([
            'success' => true,
            'message' => 'Statut mis à jour avec succès.',
            'statut_realisation' => $event->statut_realisation,
        ]);
    }

    /**
     * Supprimer un événement
     */
    public function destroy($id)
    {
        try {
            $user = Auth::user();
            
            $classe = $user->classe;
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée'
                ], 403);
            }
            
            $event = SpecialEvent::where('id', $id)
                ->where('class_id', $classe->id)
                ->first();
            
            if (!$event) {
                return response()->json([
                    'success' => false,
                    'message' => 'Événement non trouvé'
                ], 404);
            }
            
            if ($event->created_by !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Suppression non autorisée'
                ], 403);
            }
            
            $event->delete();
            
            return response()->json([
                'success' => true,
                'message' => 'Événement supprimé'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Ajouter un média (photos ou vidéos externes)
     */
    public function addMedia(Request $request)
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;
            
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée'
                ], 403);
            }
            
            // Validation selon le type
            if ($request->type === 'video') {
                $validated = $request->validate([
                    'title' => 'required|string|max:255',
                    'description' => 'nullable|string',
                    'date' => 'required|date',
                    'type' => 'required|in:photo,video',
                    'special_event_id' => 'nullable|exists:special_events,id',
                    'video_url' => 'required|url',
                    'thumbnail' => 'nullable|string',
                ]);
            } else {
                $validated = $request->validate([
                    'title' => 'required|string|max:255',
                    'description' => 'nullable|string',
                    'date' => 'required|date',
                    'type' => 'required|in:photo,video',
                    'special_event_id' => 'nullable|exists:special_events,id',
                    'media' => 'required|array',
                    'media.*' => 'file|mimes:jpg,jpeg,png|max:10240',
                ]);
            }
            
            // Vérifier la limite de 20 photos par activité
            if (!empty($validated['special_event_id']) && $validated['type'] === 'photo') {
                $existingCount = Media::where('special_event_id', $validated['special_event_id'])
                    ->where('type', 'photo')
                    ->count();
                $incoming = count($request->file('media') ?? []);
                if ($existingCount + $incoming > 20) {
                    return response()->json([
                        'success' => false,
                        'message' => "Limite de 20 photos atteinte pour cette activité ({$existingCount}/20 déjà enregistrées).",
                        'count' => $existingCount,
                    ], 422);
                }
            }

            $uploadedMedia = [];

            if ($validated['type'] === 'video') {
                // Pour les vidéos externes
                $media = Media::create([
                    'title' => $validated['title'],
                    'description' => $validated['description'] ?? null,
                    'date' => $validated['date'],
                    'type' => 'video',
                    'url' => $request->video_url,
                    'video_url' => $request->video_url,
                    'thumbnail' => $request->thumbnail ?? null,
                    'class_id' => $classe->id,
                    'special_event_id' => $validated['special_event_id'] ?? null,
                    'created_by' => $user->id,
                    'is_featured' => false,
                ]);
                $uploadedMedia[] = $media;
                
                Log::info('Vidéo externe ajoutée', [
                    'media_id' => $media->id,
                    'url' => $request->video_url
                ]);
            } else {
                // Pour les photos (upload)
                foreach ($request->file('media') as $file) {
                    $filename = time() . '_' . uniqid() . '_' . $file->getClientOriginalName();
                    $path = $file->storeAs('media/' . $classe->id, $filename, 'public');
                    
                    $media = Media::create([
                        'title' => $validated['title'],
                        'description' => $validated['description'] ?? null,
                        'date' => $validated['date'],
                        'type' => 'photo',
                        'url' => Storage::url($path),
                        'video_url' => null,
                        'thumbnail' => null,
                        'class_id' => $classe->id,
                        'special_event_id' => $validated['special_event_id'] ?? null,
                        'created_by' => $user->id,
                        'is_featured' => false,
                    ]);
                    
                    $uploadedMedia[] = $media;
                }
                
                Log::info('Photo(s) ajoutée(s)', [
                    'count' => count($uploadedMedia),
                    'class_id' => $classe->id
                ]);
            }
            
            return response()->json([
                'success' => true,
                'message' => count($uploadedMedia) . ' média(s) ajouté(s)',
                'media' => $uploadedMedia
            ]);
            
        } catch (ValidationException $e) {
            Log::error('Erreur validation média', [
                'errors' => $e->errors(),
                'type' => $request->type
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de l\'ajout du média', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Définir un média comme image à la une
     */
    public function setFeaturedMedia(Request $request, $id)
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;
            
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée.'
                ], 403);
            }
            
            $media = Media::where('id', $id)
                ->where('class_id', $classe->id)
                ->first();
            
            if (!$media) {
                return response()->json([
                    'success' => false,
                    'message' => 'Média non trouvé.'
                ], 404);
            }
            
            // Vérifier que c'est une photo
            if ($media->type !== 'photo') {
                return response()->json([
                    'success' => false,
                    'message' => 'Seules les photos peuvent être définies comme image à la une.'
                ], 400);
            }
            
            // Vérifier que le média est associé à une activité
            if (!$media->special_event_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ce média n\'est associé à aucune activité.'
                ], 400);
            }
            
            // Enlever le statut featured des autres médias de la même activité
            Media::where('special_event_id', $media->special_event_id)
                ->where('type', 'photo')
                ->where('id', '!=', $media->id)
                ->update(['is_featured' => false]);
            
            // Définir le média actuel comme featured
            $media->update(['is_featured' => true]);
            
            Log::info('Image à la une définie', [
                'media_id' => $media->id,
                'activity_id' => $media->special_event_id,
                'user_id' => $user->id
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Image à la une définie avec succès.',
                'media' => $media
            ]);
            
        } catch (\Exception $e) {
            Log::error('Erreur définition image à la une', [
                'error' => $e->getMessage(),
                'media_id' => $id
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Afficher le formulaire d'édition d'un média
     */
    public function editMedia($id)
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;
            
            if (!$classe) {
                return redirect()->back()->with('error', 'Aucune classe associée.');
            }
            
            $media = Media::where('id', $id)
                ->where('class_id', $classe->id)
                ->first();
            
            if (!$media) {
                return redirect()->route('conducteur.programmes')->with('error', 'Média non trouvé.');
            }
            
            // MODIFIÉ: utilisation de start_date
            $events = SpecialEvent::where('class_id', $classe->id)
                ->orderBy('start_date', 'desc')
                ->get()
                ->map(function($event) {
                    $event->date = $event->start_date;
                    $event->time = $event->start_time;
                    return $event;
                });
            
            return Inertia::render('Conducteur/EditMedia', [
                'media' => $media,
                'events' => $events,
                'currentClass' => $classe,
            ]);
            
        } catch (\Exception $e) {
            Log::error('Erreur édition média', ['error' => $e->getMessage()]);
            return redirect()->back()->with('error', 'Erreur: ' . $e->getMessage());
        }
    }
    
    /**
     * Mettre à jour un média
     */
    public function updateMedia(Request $request, $id)
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;
            
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée.'
                ], 403);
            }
            
            $media = Media::where('id', $id)
                ->where('class_id', $classe->id)
                ->first();
            
            if (!$media) {
                return response()->json([
                    'success' => false,
                    'message' => 'Média non trouvé.'
                ], 404);
            }
            
            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'description' => 'nullable|string',
                'date' => 'required|date',
                'special_event_id' => 'nullable|exists:special_events,id',
            ]);
            
            $media->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'date' => $validated['date'],
                'special_event_id' => $validated['special_event_id'] ?? null,
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Média mis à jour avec succès.',
                'media' => $media
            ]);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur mise à jour média', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Supprimer un média
     */
    public function deleteMedia($id)
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;
            
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée'
                ], 403);
            }
            
            $media = Media::where('id', $id)
                ->where('class_id', $classe->id)
                ->first();
            
            if (!$media) {
                return response()->json([
                    'success' => false,
                    'message' => 'Média non trouvé'
                ], 404);
            }
            
            // Supprimer le fichier uniquement pour les photos uploadées
            if ($media->type === 'photo' && $media->url && !str_contains($media->url, 'http')) {
                $path = str_replace('/storage', '', $media->url);
                Storage::disk('public')->delete($path);
            }
            
            if ($media->thumbnail) {
                $thumbnailPath = str_replace('/storage', '', $media->thumbnail);
                Storage::disk('public')->delete($thumbnailPath);
            }
            
            $media->delete();
            
            return response()->json([
                'success' => true,
                'message' => 'Média supprimé'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Récupérer les événements par mois
     */
    public function getEventsByMonth(Request $request)
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;
            
            if (!$classe) {
                return response()->json(['message' => 'Aucune classe associée'], 403);
            }
            
            $year = $request->get('year', now()->year);
            $month = $request->get('month', now()->month);
            
            $events = SpecialEvent::where('class_id', $classe->id)
                ->where('is_parish', false)
                ->whereYear('start_date', $year)
                ->whereMonth('start_date', $month)
                ->orderBy('start_date', 'asc')
                ->orderBy('start_time', 'asc')
                ->get()
                ->map(function($event) {
                    $event->date = $event->start_date;
                    $event->time = $event->start_time;
                    return $event;
                });
            
            return response()->json([
                'success' => true,
                'events' => $events
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erreur de récupération'
            ], 500);
        }
    }
    
    /**
     * Récupérer tous les médias (version simple sans filtres)
     */
    public function getGalleryMedia()
    {
        try {
            $user = Auth::user();
            $classe = $user->classe;
            
            if (!$classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe associée'
                ], 403);
            }
            
            $media = Media::where('class_id', $classe->id)
                ->with('specialEvent')
                ->orderBy('created_at', 'desc')
                ->get();
            
            return response()->json([
                'success' => true,
                'media' => $media
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de récupération'
            ], 500);
        }
    }
}
