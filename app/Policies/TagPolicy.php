<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

/**
 * A tag belongs to one user. Only that user can see, change or delete it.
 */
class TagPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Tag $tag): bool
    {
        return $this->userOwnsTag($user, $tag);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Tag $tag): bool
    {
        return $this->userOwnsTag($user, $tag);
    }

    public function delete(User $user, Tag $tag): bool
    {
        return $this->userOwnsTag($user, $tag);
    }

    public function deleteAny(User $user): bool
    {
        return true;
    }

    public function restore(User $user, Tag $tag): bool
    {
        return $this->userOwnsTag($user, $tag);
    }

    public function forceDelete(User $user, Tag $tag): bool
    {
        return $this->userOwnsTag($user, $tag);
    }

    protected function userOwnsTag(User $user, Tag $tag): bool
    {
        return $tag->user_id !== null && (int) $tag->user_id === (int) $user->getKey();
    }
}
