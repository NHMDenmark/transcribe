<?php

namespace App\Services;

use App\Models\CollaborativeField;
use App\Models\Project;

/**
 * Stores what a person (at the form, or a program through the API) answered for one specimen, and does what follows
 * every submission: validate what now has enough agreement and refresh the figures it changes. The form and the API
 * both go through here, so a submission means the same however it arrived.
 */
class Submissions
{
    public function __construct(
        private AutoValidation $validation,
        private ProjectStats $stats,
        private UserCounts $counts,
    ) {
    }

    /**
     * Each answered field replaces what this person had submitted for it: the lines are numbered in the order given,
     * and lines they had before and are no longer there are withdrawn. The caller has already checked that the
     * specimen is the project's and that the person may work on the fields.
     *
     * @param  array<int, array<int, array{value: ?string, doubt?: mixed, deducted?: mixed}>>  $answers  field id => lines;
     *         a line with a null value keeps what is there
     * @return array{equal: array, different: array, submitted: array}  per field and position, how the answers compare
     *         with the pending ones of other people
     */
    public function store(Project $project, $specimenId, array $answers, $userId, $points, ?string $displayedAt = null): array
    {
        $comparison = ['equal' => [], 'different' => [], 'submitted' => []];

        foreach ($answers as $fieldId => $lines) {
            $positions = [];
            $position = 0;

            foreach ($lines as $line) {
                $position++;
                $positions[] = $position;

                if (($line['value'] ?? null) === null) {
                    continue;
                }
                $value = $line['value'];

                // an earlier submission of this person for the same line is superseded
                CollaborativeField::where([
                    ['user_id', '=', $userId],
                    ['specimen_id', '=', $specimenId],
                    ['field_id', '=', $fieldId],
                    ['position', '=', $position],
                ])->update(['status' => 0]);

                $row = new CollaborativeField;
                $row->value = $value;
                $row->position = $position;
                $row->specimen_id = $specimenId;
                $row->field_id = $fieldId;
                $row->user_id = $userId;
                $row->doubt = $line['doubt'] ?? 0;
                $row->deducted = $line['deducted'] ?? 0;
                $row->points = $points;
                // known here, so nothing downstream has to guess it from specimen_id, which may exist in several projects
                $row->project_id = $project->id;
                $row->displayed_at = $displayedAt;
                $row->save();

                $others = CollaborativeField::where('user_id', '!=', $userId)->where('specimen_id', '=', $specimenId)
                    ->where('field_id', '=', $fieldId)->where('position', '=', $position)->where('status', '=', 1)
                    ->pluck('value')->toArray();

                foreach (array_count_values($others) as $other => $count) {
                    if ((string) $other == $value) {
                        $comparison['equal'][$fieldId][$position] = $count;
                    } else {
                        $comparison['submitted'][$fieldId][$position] = $value;
                        $comparison['different'][$fieldId][$position][$other] = $count;
                    }
                }
            }

            // the lines the person removed
            CollaborativeField::where([
                ['user_id', '=', $userId],
                ['specimen_id', '=', $specimenId],
                ['field_id', '=', $fieldId],
            ])->whereNotIn('position', $positions)->update(['status' => 0]);
        }

        $this->after($specimenId, $userId);

        return $comparison;
    }

    /** What follows every submission. */
    public function after($specimenId, $userId): void
    {
        $this->validation->forSpecimen($specimenId);
        $this->stats->update($this->stats->projectsOfSpecimen($specimenId));
        $this->counts->recount($userId);
    }
}
