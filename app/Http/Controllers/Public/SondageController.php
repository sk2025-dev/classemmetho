<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Sondage;
use App\Models\SondageReponse;
use App\Models\User;
use App\Services\SondageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Illuminate\Http\RedirectResponse as LaravelRedirectResponse;

class SondageController extends Controller
{
    public function __construct(
        private readonly SondageService $sondageService,
    ) {
    }

    public function show(Request $request, string $token): InertiaResponse|LaravelRedirectResponse
    {
        $survey = $this->findPublicSurvey($token);

        // If user is authenticated, check if they can access this survey
        if ($request->user()) {
            $member = $request->user();
            if ($this->memberCanAccessSurvey($member, $survey)) {
                return $this->renderRespondPage($survey, $member, $token);
            }
            // User authenticated but cannot access this survey
            abort(403, 'Vous n\'etes pas autorise a acceder a ce sondage.');
        }

        // Not authenticated - redirect to login with redirect back to survey
        return redirect()->route('login', ['redirect_to' => route('sondages.public.show', $token)]);
    }

    public function respond(Request $request, string $token): InertiaResponse
    {
        $survey = $this->findPublicSurvey($token);

        // Must be authenticated to respond
        abort_unless($request->user(), 403, 'Authentification requise pour repondre.');

        $member = $request->user();

        // Verify user can access this survey
        abort_unless($this->memberCanAccessSurvey($member, $survey), 403, 'Vous n\'etes pas autorise a acceder a ce sondage.');

        return $this->renderRespondPage($survey, $member, $token);
    }

    public function storeResponse(Request $request, string $token): RedirectResponse
    {
        $survey = $this->findPublicSurvey($token);

        // Must be authenticated to respond
        abort_unless($request->user(), 403, 'Authentification requise pour repondre.');

        $member = $request->user();

        // Verify user can access this survey
        abort_unless($this->memberCanAccessSurvey($member, $survey), 403, 'Vous n\'etes pas autorise a acceder a ce sondage.');

        if ($this->sondageService->resolvePublicStatus($survey) === 'Cloture') {
            return redirect()
                ->route('sondages.public.respond', $token)
                ->withErrors([
                    'survey' => 'Ce sondage est expire. Vous ne pouvez plus repondre.',
                ]);
        }

        if ($this->sondageService->hasUserResponded($survey->id, $member)) {
            return redirect()
                ->route('sondages.public.respond', $token)
                ->withErrors([
                    'survey' => 'Vous avez deja repondu a ce sondage.',
                ]);
        }

        $validated = $request->validate([
            'answers' => ['nullable', 'array'],
        ]);

        $answers = $validated['answers'] ?? [];
        $this->validateAnswers($survey->questions ?? [], $answers);

        // Build respondent profile from authenticated user's data
        $respondentProfile = [
            'genre' => $member->genre ?? null,
            'date_naissance' => $member->date_naissance?->format('Y-m-d') ?? null,
            'employment_status' => $member->employment_status ?? null,
        ];

        SondageReponse::create([
            'sondage_id' => $survey->id,
            'respondent_key' => $this->sondageService->makeRespondentKey($survey->id, $member),
            'respondent_profile' => $respondentProfile,
            'reponses' => $answers,
            'submitted_at' => now(),
        ]);

        return redirect()
            ->route('sondages.public.respond', $token)
            ->with('success', 'Votre reponse a ete enregistree.');
    }

    private function findPublicSurvey(string $token): Sondage
    {
        $survey = Sondage::query()
            ->with([
                'classe:id,nom',
                'createur:id,nom,prenom',
                'responses:id,sondage_id,respondent_profile',
            ])
            ->where('public_token', $token)
            ->firstOrFail();

        abort_unless($this->sondageService->isPubliclyAccessible($survey), 404);

        return $survey;
    }

    private function renderRespondPage(Sondage $survey, User $member, string $token): InertiaResponse
    {
        return Inertia::render('Public/Sondage/Show', [
            'publicToken' => $token,
            'survey' => $this->buildSanitizedPublicSurveyPayload($survey),
            'hasResponded' => $this->sondageService->hasUserResponded($survey->id, $member),
            'previousAnswers' => $this->sondageService->getUserResponseAnswers($survey->id, $member),
        ]);
    }

    private function buildSanitizedPublicSurveyPayload(Sondage $survey): array
    {
        $payload = $this->sondageService->buildPublicSurveyPayload($survey);

        unset($payload['classe'], $payload['createur']);

        return $payload;
    }

    private function memberCanAccessSurvey(User $member, Sondage $survey): bool
    {
        if ((int) $member->classe_id !== (int) $survey->classe_id) {
            return false;
        }

        return $this->sondageService
            ->getVisibleSondagesForUser($member)
            ->contains(fn ($item) => (int) ($item['id'] ?? 0) === (int) $survey->id);
    }

    private function validateAnswers(array $questions, array $answers): void
    {
        foreach ($questions as $index => $question) {
            $questionId = $question['id'] ?? null;

            if (!$questionId) {
                continue;
            }

            $value = $answers[$questionId] ?? null;
            $required = (bool) ($question['required'] ?? false);
            $type = $question['type'] ?? 'text';

            if ($required && ($value === null || $value === '' || $value === [])) {
                throw ValidationException::withMessages([
                    'answers' => 'La question ' . ($index + 1) . ' est obligatoire.',
                ]);
            }

            if ($value === null || $value === '') {
                continue;
            }

            if ($type === 'multiple' && !is_array($value)) {
                throw ValidationException::withMessages([
                    'answers' => 'La question ' . ($index + 1) . ' attend plusieurs choix.',
                ]);
            }

            if ($type !== 'multiple' && is_array($value)) {
                throw ValidationException::withMessages([
                    'answers' => 'La question ' . ($index + 1) . ' attend une seule reponse.',
                ]);
            }
        }
    }
}
