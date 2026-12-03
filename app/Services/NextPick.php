<?php

namespace App\Services;

use App\Models\Collaborative_fields;
use App\Models\Project;
use App\Models\Specify_fields;
use App\Models\Specimen;
use App\Models\User_categories;
use App\Models\Validate_fields;
use Illuminate\Support\Facades\Auth;

/**
 * Chooses the next specimen the current person (signed in, or an anonymous visitor by their session) should work on
 * in a project.
 *
 * Works at (specimen, field) granularity and returns ['specimen_id' => ..., 'field_id' => ...] for the first
 * outstanding combination, or [] when there is nothing left to do in this project. Both the "one field at a time" and
 * "all fields on one screen" workflows only use ['specimen_id']; the exact field to land on is resolved by
 * SpecimensController::show() (see outstanding_fields_for()).
 *
 * A combination is outstanding when the field belongs to the project, is within the person's level and not banned by
 * them, and the pair is neither validated, nor imported from Specify, nor already submitted by them. Combinations
 * with pending contributions from other people come first so consensus is reached sooner.
 */
class NextPick
{
    public function for($project_id): array
    {
        if (Auth::check()) {
            $user_id = auth()->user()->id;
            $user_points = auth()->user()->visibilityPoints();
        } else {
            $user_id = session()->getId();
            $user_points = User_categories::min('points');
        }

        $project = Project::find($project_id);
        if (!$project) {
            return [];
        }

        // specimens of this project available at the person's level
        $project_specimens = Specimen::where('project_id', '=', $project_id)->whereHas('min_user_category', function ($query) use ($user_points) {
            $query->where('points', '<=', $user_points);
        })->orderBy('id', 'asc')->pluck('specimen_id')->toArray();
        if (empty($project_specimens)) {
            return [];
        }

        // fields of this project the person may work on (level / not banned), in field order
        $project_field_ids = project_fields_for_user($project, $user_id);
        if (empty($project_field_ids)) {
            return [];
        }

        // the specimen*field combinations already resolved for this person:
        // validated within the platform, provided by the Specify import, or already submitted by them
        $done = [];
        foreach (
            Validate_fields::where('status', '=', 1)
                ->whereIn('specimen_id', $project_specimens)
                ->whereIn('field_id', $project_field_ids)
                ->get(['specimen_id', 'field_id']) as $row
        ) {
            $done[$row->specimen_id . '*' . $row->field_id] = true;
        }
        foreach (
            Specify_fields::where('status', '>', 0)
                ->whereIn('specimen_id', $project_specimens)
                ->whereIn('field_id', $project_field_ids)
                ->where('value', '!=', '')
                ->where('value', '!=', '_')
                ->get(['specimen_id', 'field_id']) as $row
        ) {
            $done[$row->specimen_id . '*' . $row->field_id] = true;
        }
        foreach (
            Collaborative_fields::where('user_id', '=', $user_id)
                ->where('status', '>', 0)
                ->whereIn('specimen_id', $project_specimens)
                ->whereIn('field_id', $project_field_ids)
                ->get(['specimen_id', 'field_id']) as $row
        ) {
            $done[$row->specimen_id . '*' . $row->field_id] = true;
        }

        // combinations skipped by this person during this session (see SpecimensController::show())
        $visited = session()->get('visited_specimen') ?: [];
        $is_visited = function ($specimen_id, $field_id) use ($visited) {
            return in_array($specimen_id . '*' . $field_id, $visited)
                || in_array($specimen_id . '*%', $visited);
        };

        // first: combinations with pending contributions from other people (so consensus is reached sooner)
        foreach (
            Collaborative_fields::where('status', '=', 1)
                ->where('user_id', '!=', $user_id)
                ->whereIn('specimen_id', $project_specimens)
                ->whereIn('field_id', $project_field_ids)
                ->orderBy('specimen_id')
                ->get(['specimen_id', 'field_id']) as $row
        ) {
            $combo = $row->specimen_id . '*' . $row->field_id;
            if (!isset($done[$combo]) && !$is_visited($row->specimen_id, $row->field_id)) {
                return ['specimen_id' => $row->specimen_id, 'field_id' => $row->field_id];
            }
        }

        // otherwise: the first specimen*field with no contribution yet
        foreach ($project_specimens as $specimen_id) {
            foreach ($project_field_ids as $field_id) {
                $combo = $specimen_id . '*' . $field_id;
                if (!isset($done[$combo]) && !$is_visited($specimen_id, $field_id)) {
                    return ['specimen_id' => $specimen_id, 'field_id' => $field_id];
                }
            }
        }

        return [];
    }
}
