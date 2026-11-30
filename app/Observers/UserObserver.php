<?php

namespace App\Observers;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class UserObserver
{
    public function updating(User $user): void
    {
        if (! $user->isDirty('is_active') || $user->is_active) {
            return;
        }

        if (Auth::id() === $user->id) {
            throw new RuntimeException("You can't deactivate your own account.");
        }

        if ($user->isLastActiveOwner()) {
            throw new RuntimeException("The last active owner can't be deactivated.");
        }
    }

    public function deleting(User $user): void
    {
        if ($user->isLastActiveOwner()) {
            throw new RuntimeException("The last active owner can't be deleted.");
        }
    }
}
