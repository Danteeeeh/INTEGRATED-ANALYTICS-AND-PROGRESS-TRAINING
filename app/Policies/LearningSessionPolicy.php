<?php

namespace App\Policies;

use App\Models\LearningSession;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class LearningSessionPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('learning_modality.view')
            && ($user->isAdmin() || $user->isInstructor() || $user->isStudent());
    }

    public function view(User $user, LearningSession $session): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isInstructor()) {
            return $session->class?->instructor_id === $user->id;
        }

        if ($user->isStudent()) {
            return $session->class?->enrollments()
                ->where('student_id', $user->id)
                ->where('status', 'active')
                ->exists() ?? false;
        }

        return false;
    }

    public function export(User $user): bool
    {
        return $user->hasPermission('learning_modality.export')
            && ($user->isAdmin() || $user->isInstructor());
    }
}
