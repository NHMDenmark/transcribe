<?php

namespace App\Services;

use App\Models\Collaborative_fields;
use App\Models\Validate_fields;

/**
 * Turns submissions into validated values. A value is validated when the submissions that agree on it add up to
 * POINTS_NEEDED (the points of a submission are those of the level of the person who made it). The validated value
 * replaces the earlier one for the same line, the submissions that agree are accepted, the others rejected, and the
 * figures of the people concerned are recounted (which may move them up a level).
 */
class AutoValidation
{
    public const POINTS_NEEDED = 60;

    public function __construct(private UserCounts $counts)
    {
    }

    /** Validates what the pending submissions on one specimen agree on; called after each submission. */
    public function forSpecimen($specimenId): void
    {
        foreach ($this->agreed()->where('specimen_id', '=', $specimenId)->get()->toArray() as $record) {
            $this->validate($record, 'system');
        }
    }

    /** The same for every specimen (platform:autovalidate), e.g. after the points of the levels were changed. */
    public function all(): int
    {
        $records = $this->agreed()->get()->toArray();
        foreach ($records as $record) {
            $this->validate($record, 'system');
        }

        return count($records);
    }

    /**
     * Records a validated value for a line (specimen, field, position) and settles the submissions on that line.
     *
     * @param  array{specimen_id: mixed, field_id: int, position: int, value: string, project_id?: int|null}  $record
     * @param  int|string  $agent  who validated it: a user id, or 'system'
     */
    public function validate(array $record, $agent): int
    {
        $line = [
            ['specimen_id', '=', $record['specimen_id']],
            ['field_id', '=', $record['field_id']],
            ['position', '=', $record['position']],
        ];

        // the earlier validated value of the line is superseded
        Validate_fields::where($line)->where('status', '=', 1)->update(['status' => 0]);

        $valid = new Validate_fields;
        $valid->value = $record['value'];
        $valid->position = $record['position'];
        $valid->specimen_id = $record['specimen_id'];
        $valid->field_id = $record['field_id'];
        $valid->user_id = $agent;
        $valid->status = 1;
        $valid->project_id = $record['project_id'] ?? null;
        $valid->save();

        // submissions that agree are accepted (2), the others rejected (3)
        Collaborative_fields::where($line)->where('status', '>', 0)->where('value', '=', $record['value'])
            ->update(['status' => 2, 'validation_id' => $valid->id]);
        Collaborative_fields::where($line)->where('status', '>', 0)->where('value', '!=', $record['value'])
            ->update(['status' => 3, 'validation_id' => $valid->id]);

        $this->counts->recount(Collaborative_fields::where('validation_id', '=', $valid->id)->where('status', '=', 2)->pluck('user_id')->all());

        return $valid->id;
    }

    /** Pending submissions grouped by line and value, where the agreeing ones reach the points needed. */
    private function agreed()
    {
        return Collaborative_fields::groupBy('specimen_id', 'field_id', 'position', 'value', 'project_id')
            ->selectRaw('specimen_id, field_id, position, value, project_id, sum(points) as sumpoints')
            ->where('status', '=', 1)
            ->having('sumpoints', '>=', self::POINTS_NEEDED);
    }
}
