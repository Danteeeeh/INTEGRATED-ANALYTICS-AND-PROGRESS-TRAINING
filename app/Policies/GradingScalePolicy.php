<?php

namespace App\Policies;

use App\Models\GradingScale;
use App\Models\User;

class GradingScalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('grading_scales.view');
    }

    public function view(User $user, GradingScale $scale): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() && $user->hasPermission('grading_scales.create');
    }

    public function update(User $user, GradingScale $scale): bool
    {
        return $user->isAdmin() && $user->hasPermission('grading_scales.update');
    }

    public function delete(User $user, GradingScale $scale): bool
    {
        return $user->isAdmin() && $user->hasPermission('grading_scales.delete');
    }
}
