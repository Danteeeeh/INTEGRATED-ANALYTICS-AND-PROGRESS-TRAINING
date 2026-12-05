<?php

namespace App\Policies;

use App\Models\HomeBasedSubmission;
use App\Models\User;

class HomeBasedSubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('home_assessments.view');
    }

    public function view(User $user, HomeBasedSubmission $submission): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isInstructor()) {
            return (int) $submission->item?->class?->instructor_id === (int) $user->id;
        }

        if ($user->isStudent()) {
            return (int) $submission->student_id === (int) $user->id;
        }

        return false;
    }

    public function submit(User $user, HomeBasedSubmission $submission): bool
    {
        return $user->isStudent()
            && $user->hasPermission('home_assessments.submit')
            && (int) $submission->student_id === (int) $user->id;
    }

    public function evaluate(User $user, HomeBasedSubmission $submission): bool
    {
        return $user->isInstructor()
            && $user->hasPermission('home_assessments.evaluate')
            && (int) $submission->item?->class?->instructor_id === (int) $user->id;
    }
}
