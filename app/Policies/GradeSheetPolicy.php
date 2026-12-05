<?php

namespace App\Policies;

use App\Models\GradeSheet;
use App\Models\User;

class GradeSheetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('grade_sheets.view');
    }

    public function view(User $user, GradeSheet $sheet): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->isAdmin() || $user->isAaStaff()) {
            return true;
        }

        if ($user->isInstructor()) {
            return (int) $sheet->instructor_id === (int) $user->id
                || (int) $sheet->class?->instructor_id === (int) $user->id;
        }

        if ($user->isStudent()) {
            return $sheet->isPublished() && $sheet->class?->enrollments()
                ->where('student_id', $user->id)
                ->where('status', 'active')
                ->exists();
        }

        return false;
    }

    public function compute(User $user, GradeSheet $sheet): bool
    {
        return $user->hasPermission('grade_sheets.compute')
            && $sheet->teacherCanEdit()
            && $user->isInstructor()
            && (int) $sheet->class?->instructor_id === (int) $user->id;
    }

    public function submit(User $user, GradeSheet $sheet): bool
    {
        return $this->compute($user, $sheet) && $sheet->teacherCanEdit();
    }

    public function review(User $user, GradeSheet $sheet): bool
    {
        return $user->isAaStaff()
            && $user->hasPermission('grade_sheets.review')
            && $sheet->status === GradeSheet::STATUS_SUBMITTED_FOR_REVIEW;
    }

    public function approve(User $user, GradeSheet $sheet): bool
    {
        return $user->isAaStaff()
            && $user->hasPermission('grade_sheets.approve')
            && $sheet->status === GradeSheet::STATUS_UNDER_ACADEMIC_REVIEW;
    }

    public function returnForCorrection(User $user, GradeSheet $sheet): bool
    {
        return $user->isAaStaff()
            && $user->hasPermission('grade_sheets.return')
            && in_array($sheet->status, [GradeSheet::STATUS_UNDER_ACADEMIC_REVIEW, GradeSheet::STATUS_APPROVED], true);
    }

    public function publish(User $user, GradeSheet $sheet): bool
    {
        return $user->isAaStaff()
            && $user->hasPermission('grade_sheets.publish')
            && $sheet->status === GradeSheet::STATUS_APPROVED;
    }

    public function lock(User $user, GradeSheet $sheet): bool
    {
        return $user->isAaStaff()
            && $user->hasPermission('grade_sheets.lock')
            && $sheet->status === GradeSheet::STATUS_PUBLISHED;
    }

    public function adjust(User $user, GradeSheet $sheet): bool
    {
        return $user->isAaStaff() && $user->hasPermission('grade_sheets.adjust');
    }
}
