<?php

namespace App\Services;

use App\Models\Collaborative_fields;
use App\Models\User;
use App\Models\User_categories;

/**
 * How many submissions of each person are valid, rejected or still waiting (stored on the user for the rankings),
 * and the level that goes with it: a person moves up to the highest level whose number of valid submissions they
 * reach. Levels are never lowered here.
 */
class UserCounts
{
    /**
     * @param  int|string|array<int|string>|null  $userIds  one person, several, or null for everybody; an anonymous
     *                                                     visitor (a session id) has no row to recount
     */
    public function recount($userIds = null): void
    {
        ini_set('max_execution_time', 0);

        if ($userIds === null) {
            $users = User::orderBy('name', 'asc')->get();
        } else {
            $ids = array_filter((array) $userIds, 'is_numeric');
            if (! $ids) {
                return;
            }
            $users = User::whereIn('id', $ids)->get();
        }

        $levels = User_categories::where('id', '!=', 0)->orderBy('points')->get();

        foreach ($users as $user) {
            $user->validated = $this->count(2, $user->id);
            $user->rejected = $this->count(3, $user->id);
            $user->submitted = $this->count(1, $user->id);

            $points = $user->user_categories->points ?? 0;
            foreach ($levels as $level) {
                if ($level->points > $points && $user->validated >= $level->validations_required) {
                    $user->category = $level->id;
                }
            }

            $user->save();
        }
    }

    private function count(int $status, $userId): int
    {
        return Collaborative_fields::where('status', '=', $status)->groupBy('specimen_id', 'field_id')->where('user_id', '=', "$userId")->get()->count();
    }
}
