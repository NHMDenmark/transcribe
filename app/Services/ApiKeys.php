<?php

namespace App\Services;

use App\Models\User;

/**
 * The keys with which a program uses the API as a user. A key acts as that user in every way: level, points,
 * progression, and everything they may see and do at the form.
 *
 * Only administrators make and revoke them (a root account's only root), because a key lets its holder submit in
 * that person's name. Users see and revoke the keys of their own account in their profile.
 */
class ApiKeys
{
    public function create(User $for, string $name): string
    {
        return $for->createToken($name)->plainTextToken;
    }

    public function mayCreateFor(User $actor, User $target): bool
    {
        return ! $target->anonymized_at && $this->mayManage($actor, $target);
    }

    /** Whether this person sees the keys of an account in the list and may revoke them. */
    public function mayManage(User $actor, ?User $owner): bool
    {
        return $actor->isAdmin() && (! $owner?->hasRole('root') || $actor->hasRole('root'));
    }
}
