<?php

namespace App\Policies;

use App\Models\ClassModel;
use App\Models\Enrollment;
use App\Models\MediaFile;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class MediaFilePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('media.view');
    }

    public function view(User $user, MediaFile $mediaFile): bool
    {
        if (! $user->hasPermission('media.view')) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($mediaFile->uploader_id === $user->id) {
            return true;
        }

        if ($user->isInstructor()) {
            return true;
        }

        if ($user->isStudent()) {
            return $this->studentCanAccess($user, $mediaFile);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('media.create');
    }

    public function update(User $user, MediaFile $mediaFile): bool
    {
        if (! $user->hasPermission('media.update')) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $mediaFile->uploader_id === $user->id;
    }

    public function delete(User $user, MediaFile $mediaFile): bool
    {
        if (! $user->hasPermission('media.delete')) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $mediaFile->uploader_id === $user->id;
    }

    public function download(User $user, MediaFile $mediaFile): bool
    {
        if (! $user->hasPermission('media.download')) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($mediaFile->uploader_id === $user->id) {
            return true;
        }

        if ($user->isInstructor()) {
            return true;
        }

        if ($user->isStudent()) {
            return $this->studentCanAccess($user, $mediaFile);
        }

        return false;
    }

    /**
     * A student may open a file only when it belongs to content they are
     * actively enrolled in: their own submission files, lesson materials or
     * module attachments in their courses, or assignment attachments for
     * their classes/courses. Without this branch the policy denied every
     * student, so the download/serve routes could not enforce authorization
     * at all and only checked "is logged in".
     */
    protected function studentCanAccess(User $user, MediaFile $mediaFile): bool
    {
        if ($mediaFile->submissionFiles()
            ->whereHas('submission', fn ($q) => $q->where('student_id', $user->id))
            ->exists()) {
            return true;
        }

        $classIds = Enrollment::where('student_id', $user->id)
            ->where('status', 'active')
            ->pluck('class_id');

        if ($classIds->isEmpty()) {
            return false;
        }

        $courseIds = ClassModel::whereIn('id', $classIds)->pluck('course_id');

        if ($mediaFile->lessons()
            ->whereHas('module', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->exists()) {
            return true;
        }

        if ($mediaFile->moduleAttachments()
            ->whereHas('module', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->exists()) {
            return true;
        }

        return $mediaFile->assignmentAttachments()
            ->whereHas('assignment', fn ($q) => $q
                ->whereIn('class_id', $classIds)
                ->orWhereIn('course_id', $courseIds))
            ->exists();
    }
}
