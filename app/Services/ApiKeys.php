<?php

namespace App\Services;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The keys with which a program uses the API as a user. A key acts as that user in every way (level, points, what
 * they may see) and is limited to the projects it was made for, written in its abilities.
 *
 * Who may make and revoke them: administrators, for any account (a root account only by root); a project manager,
 * for ordinary users and for themselves, and only for projects they manage - a key lets its holder submit in that
 * person's name, with that person's weight.
 */
class ApiKeys
{
    public const EVERY_PROJECT = 'projects:all';

    /** @param  array<int>|null  $projectIds  null = every project */
    public function create(User $for, string $name, ?array $projectIds): string
    {
        $abilities = $projectIds === null
            ? [self::EVERY_PROJECT]
            : array_map(fn ($id) => 'project:' . (int) $id, array_values($projectIds));

        return $for->createToken($name, $abilities)->plainTextToken;
    }

    /** @return array<int>|null  the projects a key works on; null = every project */
    public function projectIds(PersonalAccessToken $key): ?array
    {
        $abilities = (array) $key->abilities;
        if (in_array(self::EVERY_PROJECT, $abilities, true)) {
            return null;
        }

        $ids = [];
        foreach ($abilities as $ability) {
            if (preg_match('/^project:(\d+)$/', (string) $ability, $m)) {
                $ids[] = (int) $m[1];
            }
        }

        return $ids;
    }

    public function covers(PersonalAccessToken $key, int $projectId): bool
    {
        $ids = $this->projectIds($key);

        return $ids === null || in_array($projectId, $ids, true);
    }

    public function mayCreateFor(User $actor, User $target): bool
    {
        if ($target->anonymized_at) {
            return false;
        }
        if ($actor->isAdmin()) {
            return ! $target->hasRole('root') || $actor->hasRole('root');
        }

        return $actor->hasRole('project_manager') && ($target->id === $actor->id || $target->hasRole('user'));
    }

    /** Whether this person sees a key in the list and may revoke it (everybody may revoke their own, in their profile). */
    public function mayManage(User $actor, PersonalAccessToken $key): bool
    {
        $owner = $key->tokenable;
        if ($actor->isAdmin()) {
            return ! ($owner && $owner->hasRole('root')) || $actor->hasRole('root');
        }

        $ids = $this->projectIds($key);

        return $actor->hasRole('project_manager') && $ids !== null && $ids !== []
            && array_diff($ids, array_map('intval', $actor->managedProjectIds())) === [];
    }
}
