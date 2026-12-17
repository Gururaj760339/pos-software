<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Business logic for staff account management, kept out of the controller
 * per the approved Service Layer architecture (POS_DEVELOPMENT_PLAN.md §4/§5).
 */
class UserService
{
    public function create(array $data): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'is_active' => true,
        ]);

        $user->syncRoles([$data['role']]);

        activity()
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->withProperties(['role' => $data['role']])
            ->log('user_created');

        return $user;
    }

    public function update(User $user, array $data): User
    {
        $previousRole = $user->getRoleNames()->first();

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        if ($previousRole !== $data['role']) {
            $user->syncRoles([$data['role']]);

            activity()
                ->causedBy(auth()->user())
                ->performedOn($user)
                ->withProperties(['from' => $previousRole, 'to' => $data['role']])
                ->log('user_role_changed');
        }

        return $user;
    }

    /**
     * Deactivates and soft-deletes the user. Never a hard delete (§3.1) —
     * the row (and its future FK references) must remain resolvable.
     */
    public function deactivate(User $user): void
    {
        $user->is_active = false;
        $user->save();
        $user->delete();

        activity()
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->log('user_deactivated');
    }

    public function reactivate(User $user): void
    {
        $user->restore();
        $user->is_active = true;
        $user->save();

        activity()
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->log('user_reactivated');
    }
}
