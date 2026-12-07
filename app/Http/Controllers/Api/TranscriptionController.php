<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Field;
use App\Models\Project;
use App\Models\Specimen;
use App\Models\UserCategory;
use App\Models\ValidatedField;
use App\Services\ApiAnswers;
use App\Services\ApiKeys;
use App\Services\FieldDescription;
use App\Services\NextPick;
use App\Services\Submissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * What a person does at the transcription form, for a program using a user's API key: see the projects, get the next
 * specimen that needs them, submit values, or skip. The program is that user: same level, points, progression and
 * validation. See docs/api.md.
 */
class TranscriptionController extends Controller
{
    /** How long a skipped field is not offered again (at the form: the browser session). */
    private const SKIP_HOURS = 24;

    public function me(Request $request, ApiKeys $keys)
    {
        $user = $request->user();

        return [
            'name' => $user->name,
            'level' => $user->user_categories->category ?? null,
            'points' => $this->points($user),
            'submissions' => ['pending' => (int) $user->submitted, 'validated' => (int) $user->validated, 'rejected' => (int) $user->rejected],
            'key' => ['name' => $user->currentAccessToken()->name, 'projects' => $keys->projectIds($user->currentAccessToken()) ?? 'all'],
        ];
    }

    public function projects(Request $request, ApiKeys $keys)
    {
        $ids = $keys->projectIds($request->user()->currentAccessToken());

        return [
            'projects' => Project::visibleTo($request->user())
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
                ->orderBy('id')->get()
                ->map(fn (Project $project) => $this->summary($project))
                ->all(),
        ];
    }

    public function project(Request $request, $project, FieldDescription $descriptions)
    {
        $project = $this->find($request, $project);
        $allowed = project_fields_for_user($project, $request->user()->id);

        return $this->summary($project) + ['fields' => $this->describe($allowed, $descriptions, $this->language($request))];
    }

    /** The next specimen with something this user has still to answer, and those fields. */
    public function next(Request $request, $project, NextPick $picker, FieldDescription $descriptions)
    {
        $project = $this->find($request, $project);
        $user = $request->user();

        // ?fields=3,7 for a program that only does some of them
        $only = $request->filled('fields') ? array_map('intval', explode(',', (string) $request->query('fields'))) : null;
        $skipped = array_keys($this->skips($user->id, $project->id));

        $pick = $picker->for($project->id, $skipped, $only);
        if (! $pick) {
            return ['specimen' => null, 'fields' => []];
        }

        $specimen = Specimen::where('project_id', $project->id)->where('specimen_id', $pick['specimen_id'])->firstOrFail();
        $outstanding = array_filter(
            outstanding_fields_for($specimen->specimen_id, $project, $user->id),
            fn ($id) => ! in_array($specimen->specimen_id . '*' . $id, $skipped, true) && ($only === null || in_array($id, $only))
        );

        return [
            'specimen' => ['id' => (string) $specimen->specimen_id, 'images' => $this->images($specimen)],
            'fields' => $this->describe($outstanding, $descriptions, $this->language($request)),
        ];
    }

    public function submit(Request $request, $project, $specimen, ApiAnswers $reader, Submissions $submissions)
    {
        $project = $this->find($request, $project);
        $this->specimen($request, $project, $specimen);
        $user = $request->user();

        $answers = $reader->read($request->input('fields'), project_fields_for_user($project, $user->id));
        $comparison = $submissions->store($project, $specimen, $answers, $user->id, $this->points($user));

        $differences = [];
        foreach ($comparison['different'] as $fieldId => $positions) {
            foreach ($positions as $position => $others) {
                $differences[] = [
                    'field_id' => $fieldId,
                    'line' => $position,
                    'yours' => $comparison['submitted'][$fieldId][$position],
                    'others' => collect($others)->map(fn ($count, $value) => ['value' => (string) $value, 'users' => $count])->values()->all(),
                ];
            }
        }

        return response()->json([
            'saved' => array_keys($answers),
            'validated' => ValidatedField::where('specimen_id', $specimen)->where('status', 1)->whereIn('field_id', array_keys($answers))
                ->orderBy('field_id')->orderBy('position')->get()
                ->map(fn ($v) => ['field_id' => (int) $v->field_id, 'line' => (int) $v->position, 'value' => (string) $v->value])->all(),
            // as the form shows after submitting; submitting the field again replaces your answer
            'differences' => $differences,
        ], 201);
    }

    /** "I cannot answer this": these fields (or every field of the specimen) are not offered again for a while. */
    public function skip(Request $request, $project, $specimen)
    {
        $project = $this->find($request, $project);
        $this->specimen($request, $project, $specimen);
        $user = $request->user();

        $data = $request->validate(['fields' => 'sometimes|array', 'fields.*' => 'integer']);
        $allowed = array_map('intval', project_fields_for_user($project, $user->id));
        $fields = isset($data['fields']) ? array_intersect(array_map('intval', $data['fields']), $allowed) : $allowed;

        $skips = $this->skips($user->id, $project->id);
        foreach ($fields as $fieldId) {
            $skips[$specimen . '*' . $fieldId] = now()->addHours(self::SKIP_HOURS)->timestamp;
        }
        Cache::put($this->skipKey($user->id, $project->id), $skips, now()->addHours(self::SKIP_HOURS));

        return ['skipped' => array_values($fields)];
    }

    /** A project the user may see and the key was made for; anything else does not exist for this key. */
    private function find(Request $request, $id): Project
    {
        $project = Project::visibleTo($request->user())->find($id);
        abort_unless($project && app(ApiKeys::class)->covers($request->user()->currentAccessToken(), (int) $project->id), 404, 'No such project for this key.');

        return $project;
    }

    /** A specimen of the project, within the user's level. */
    private function specimen(Request $request, Project $project, $specimenId): Specimen
    {
        $points = $request->user()->visibilityPoints();
        $specimen = Specimen::where('project_id', $project->id)->where('specimen_id', $specimenId)
            ->where(fn ($q) => $q->whereNull('min_user_level')
                ->orWhereHas('min_user_category', fn ($c) => $c->where('points', '<=', $points)))
            ->first();
        abort_unless($specimen !== null, 404, 'No such specimen in this project.');

        return $specimen;
    }

    private function points($user): int
    {
        return (int) ($user->user_categories->points ?? UserCategory::min('points'));
    }

    private function summary(Project $project): array
    {
        return [
            'id' => $project->id,
            'name' => $project->name,
            'specimens' => (int) $project->specimens_count,
            'completed_percent' => round($project->completed_percent, 2),
        ];
    }

    /** @param  array<int>  $ids  in the order to return them */
    private function describe(array $ids, FieldDescription $descriptions, string $language): array
    {
        $fields = Field::with('options')->whereIn('id', $ids)->get()->keyBy('id');

        return array_values(array_map(fn ($id) => $descriptions->of($fields[$id], $language), array_filter($ids, fn ($id) => isset($fields[$id]))));
    }

    private function images(Specimen $specimen): array
    {
        return array_values(array_map(
            fn ($image) => preg_match('~^https?://~i', $image) ? $image : url($image),
            array_filter(array_map('trim', explode('|', (string) $specimen->images)))
        ));
    }

    /** ?lang=da: the language of the questions, instructions and option labels (values do not change). */
    private function language(Request $request): string
    {
        $language = (string) $request->query('lang', 'en');

        return preg_match('/^[A-Za-z]{2,3}$/', $language) ? $language : 'en';
    }

    /** @return array<string, int>  "specimen*field" => until when */
    private function skips(int $userId, int $projectId): array
    {
        return array_filter(Cache::get($this->skipKey($userId, $projectId), []), fn ($until) => $until > now()->timestamp);
    }

    private function skipKey(int $userId, int $projectId): string
    {
        return "api-skips:$userId:$projectId";
    }
}
