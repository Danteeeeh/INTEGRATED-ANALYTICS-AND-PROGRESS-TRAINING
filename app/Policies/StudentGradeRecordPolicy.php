<?php

namespace App\Policies;

use App\Models\StudentGradeRecord;
use App\Models\User;

class StudentGradeRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('grade_sheets.view') || $user->isStudent();
    }

    public function view(User $user, StudentGradeRecord $record): bool
    {
        if ($user->isAdmin() || $user->isAaStaff()) {
            return true;
        }

        if ($user->isInstructor()) {
            return (int) $record->class?->instructor_id === (int) $user->id;
        }

        if ($user->isStudent()) {
            return (int) $record->student_id === (int) $user->id
                && $record->is_official
                && in_array($record->status, ['published', 'locked'], true);
        }

        return false;
    }

    public function adjust(User $user, StudentGradeRecord $record): bool
    {
        return $user->isAaStaff()
            && $user->hasPermission('grade_sheets.adjust')
            && $record->is_official
            && in_array($record->status, [StudentGradeRecord::STATUS_PUBLISHED, StudentGradeRecord::STATUS_LOCKED], true);
    }
}
