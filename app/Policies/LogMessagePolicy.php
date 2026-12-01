<?php

namespace App\Policies;

use App\Models\User;
use Yoeriboven\LaravelLogDb\Models\LogMessage;

/**
 * The log table is shared by every user and holds exception messages, store URLs and
 * other users' product URLs, so only an admin can view or delete it.
 */
class LogMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, LogMessage $logMessage): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, LogMessage $logMessage): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }
}
