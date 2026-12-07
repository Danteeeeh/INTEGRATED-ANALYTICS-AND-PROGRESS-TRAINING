<?php

namespace App\Services;

use App\Mail\NotificationEmail;
use App\Models\Assignment;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Notification;
use App\Models\Quiz;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\VirtualClass;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public function createNotification(array $data): Notification
    {
        return DB::transaction(function () use ($data) {
            $notification = Notification::create([
                'user_id' => $data['user_id'],
                'title' => $data['title'],
                'body' => $data['message'],
                'type' => $data['type'] ?? 'info',
                'link_url' => $data['link'] ?? null,
                'data' => $data['data'] ?? null,
                'read_at' => null,
                'status' => 'pending',
            ]);

            // Check if user wants email notifications for this type
            $this->sendEmailNotificationIfEnabled($notification);

            return $notification;
        });
    }

    public function createBulkNotification(array $userIds, array $data): void
    {
        DB::transaction(function () use ($userIds, $data) {
            $notifications = [];

            foreach ($userIds as $userId) {
                $notifications[] = [
                    'user_id' => $userId,
                    'title' => $data['title'],
                    'body' => $data['message'],
                    'type' => $data['type'] ?? 'info',
                    'link_url' => $data['link'] ?? null,
                    'data' => $data['data'] ?? null,
                    'read_at' => null,
                    'status' => 'pending',
                    'created_at' => now(),
                ];
            }

            Notification::insert($notifications);

            // Send email notifications to users who have enabled them
            foreach ($userIds as $userId) {
                $user = User::find($userId);
                if ($user && $this->shouldSendEmailNotification($user, $data['type'] ?? 'info')) {
                    $this->sendEmailNotification($user, $data);
                }
            }
        });
    }

    public function markAsRead(Notification $notification): Notification
    {
        $notification->update([
            'read_at' => now(),
            'status' => 'read',
        ]);

        return $notification;
    }

    public function markAllAsRead(int $userId): int
    {
        return Notification::where('user_id', $userId)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'status' => 'read',
            ]);
    }

    public function getUnreadCount(int $userId): int
    {
        return Notification::where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function getUserNotifications(int $userId, int $limit = 20)
    {
        return Notification::where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    public function sendAssignmentDueNotification(array $userIds, string $assignmentTitle, string $dueDate, string $link): void
    {
        $this->createBulkNotification($userIds, [
            'title' => 'Assignment Due Soon',
            'message' => "Assignment '{$assignmentTitle}' is due on {$dueDate}",
            'type' => 'assignment',
            'link' => $link,
            'data' => [
                'assignment_title' => $assignmentTitle,
                'due_date' => $dueDate,
            ],
        ]);
    }

    public function sendQuizScheduledNotification(array $userIds, string $quizTitle, string $scheduledDate, string $link): void
    {
        $this->createBulkNotification($userIds, [
            'title' => 'Quiz Scheduled',
            'message' => "Quiz '{$quizTitle}' is scheduled for {$scheduledDate}",
            'type' => 'quiz',
            'link' => $link,
            'data' => [
                'quiz_title' => $quizTitle,
                'scheduled_date' => $scheduledDate,
            ],
        ]);
    }

    public function sendGradePostedNotification(int $userId, string $gradeType, string $gradeValue, string $link): void
    {
        $this->createNotification([
            'user_id' => $userId,
            'title' => 'New Grade Posted',
            'message' => "Your grade for {$gradeType} has been posted: {$gradeValue}",
            'type' => 'grade',
            'link' => $link,
            'data' => [
                'grade_type' => $gradeType,
                'grade_value' => $gradeValue,
            ],
        ]);
    }

    public function sendAnnouncementNotification(array $userIds, string $announcementTitle, string $link): void
    {
        $this->createBulkNotification($userIds, [
            'title' => 'New Announcement',
            'message' => $announcementTitle,
            'type' => 'announcement',
            'link' => $link,
            'data' => [
                'announcement_title' => $announcementTitle,
            ],
        ]);
    }

    public function sendEnrollmentConfirmationNotification(int $userId, string $courseName, string $className): void
    {
        $this->createNotification([
            'user_id' => $userId,
            'title' => 'Enrollment Confirmed',
            'message' => "You have been successfully enrolled in {$courseName} - {$className}",
            'type' => 'enrollment',
            'link' => route('student.dashboard'),
            'data' => [
                'course_name' => $courseName,
                'class_name' => $className,
            ],
        ]);
    }

    public function sendVirtualClassReminderNotification(array $userIds, string $className, string $meetingTime, string $meetingLink): void
    {
        $this->createBulkNotification($userIds, [
            'title' => 'Virtual Class Reminder',
            'message' => "Virtual class '{$className}' starts at {$meetingTime}",
            'type' => 'virtual_class',
            'link' => $meetingLink,
            'data' => [
                'class_name' => $className,
                'meeting_time' => $meetingTime,
                'meeting_link' => $meetingLink,
            ],
        ]);
    }

    /**
     * Create an in-app notification for every active student in a virtual
     * class. This is intentionally separate from the email method below: a
     * scheduled class should immediately appear in the student's bell/popup
     * without forcing an email or depending on mail configuration.
     */
    public function sendVirtualClassScheduledNotification(VirtualClass $virtualClass): int
    {
        return $this->notifyVirtualClassStudents(
            $virtualClass,
            'Virtual class scheduled',
            "Virtual class '{$virtualClass->title}' is scheduled for ".self::meetingTime($virtualClass).'.',
            'scheduled'
        );
    }

    /**
     * Tell enrolled students when the instructor starts the room, so a
     * student already browsing the LMS sees an actionable live-class alert.
     */
    public function sendVirtualClassStartedNotification(VirtualClass $virtualClass): int
    {
        return $this->notifyVirtualClassStudents(
            $virtualClass,
            'Virtual class is live',
            "Virtual class '{$virtualClass->title}' is live now. Join from your class page.",
            'started'
        );
    }

    protected function notifyVirtualClassStudents(
        VirtualClass $virtualClass,
        string $title,
        string $message,
        string $event
    ): int {
        $studentIds = Enrollment::query()
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->when(
                $virtualClass->class_id,
                fn ($query) => $query->where('class_id', $virtualClass->class_id),
                fn ($query) => $query->whereHas('class', fn ($class) => $class->where('course_id', $virtualClass->course_id))
            )
            ->pluck('student_id')
            ->unique()
            ->values();

        if ($studentIds->isEmpty()) {
            return 0;
        }

        $link = $virtualClass->class_id
            ? route('student.classes.virtual_classes.show', [$virtualClass->class_id, $virtualClass->getKey()])
            : route('student.virtual-classes.index');
        $created = 0;

        DB::transaction(function () use ($studentIds, $virtualClass, $title, $message, $event, $link, &$created): void {
            foreach ($studentIds as $studentId) {
                $alreadySent = Notification::query()
                    ->where('user_id', $studentId)
                    ->where('type', 'virtual_class')
                    ->where('title', $title)
                    ->where('notifiable_type', VirtualClass::class)
                    ->where('notifiable_id', $virtualClass->getKey())
                    ->exists();

                if ($alreadySent) {
                    continue;
                }

                Notification::create([
                    'user_id' => $studentId,
                    'type' => 'virtual_class',
                    'title' => $title,
                    'body' => $message,
                    'notifiable_type' => VirtualClass::class,
                    'notifiable_id' => $virtualClass->getKey(),
                    'data' => [
                        'event' => $event,
                        'course_id' => $virtualClass->course_id,
                        'class_id' => $virtualClass->class_id,
                        'virtual_class_id' => $virtualClass->getKey(),
                        'class_title' => $virtualClass->title,
                        'category' => 'virtual_classes',
                    ],
                    'read_at' => null,
                    'link_url' => $link,
                    'channel' => 'in_app',
                    'status' => 'sent',
                    'is_read' => false,
                ]);

                $created++;
            }
        });

        return $created;
    }

    protected static function meetingTime(VirtualClass $virtualClass): string
    {
        return Carbon::parse($virtualClass->meeting_date->format('Y-m-d').' '.$virtualClass->start_time)
            ->format('M j, Y g:i A');
    }

    /**
     * Notify active enrolled students when a module is published.
     */
    public function sendModulePublishedNotification(Module $module): int
    {
        if ($module->status !== Module::STATUS_PUBLISHED) {
            return 0;
        }

        $module->loadMissing('course');
        $course = $module->course;
        if (! $course) {
            return 0;
        }

        $studentIds = $this->activeStudentIdsForCourse($course->id, null);

        return $this->createPublishedContentNotifications(
            studentIds: $studentIds,
            notifiable: $module,
            type: 'module',
            category: 'modules',
            courseId: $course->id,
            title: 'New module published',
            message: "New module '{$module->title}' is now available in ".($course->code ?: $course->title).'.',
            link: route('student.courses.modules.show', [$course->id, $module->id]),
            extraData: [
                'module_id' => $module->id,
                'item_title' => $module->title,
            ],
        );
    }

    /**
     * Notify active enrolled students when a lesson is published.
     */
    public function sendLessonPublishedNotification(Lesson $lesson): int
    {
        if ($lesson->status !== Lesson::STATUS_PUBLISHED) {
            return 0;
        }

        $lesson->loadMissing('module.course');
        $module = $lesson->module;
        $course = $module?->course;
        if (! $module || ! $course) {
            return 0;
        }

        $studentIds = $this->activeStudentIdsForCourse($course->id, null);

        return $this->createPublishedContentNotifications(
            studentIds: $studentIds,
            notifiable: $lesson,
            type: 'lesson',
            category: 'modules',
            courseId: $course->id,
            title: 'New lesson published',
            message: "New lesson '{$lesson->title}' is now available in ".($course->code ?: $course->title).'.',
            link: route('student.courses.modules.lessons.show', [$course->id, $module->id, $lesson->id]),
            extraData: [
                'module_id' => $module->id,
                'lesson_id' => $lesson->id,
                'item_title' => $lesson->title,
            ],
        );
    }

    /**
     * Notify active enrolled students when an assignment is published.
     */
    public function sendAssignmentPublishedNotification(Assignment $assignment): int
    {
        if ($assignment->status !== Assignment::STATUS_PUBLISHED) {
            return 0;
        }

        $assignment->loadMissing('class.course', 'module.course', 'lesson.module.course');
        $course = $assignment->class?->course
            ?? $assignment->module?->course
            ?? $assignment->lesson?->module?->course;

        if (! $course) {
            return 0;
        }

        $studentIds = $this->activeStudentIdsForCourse($course->id, $assignment->class_id);
        $dueText = $assignment->due_date
            ? ' Due '.$assignment->due_date->format('M j, Y g:i A').'.'
            : '';

        return $this->createPublishedContentNotifications(
            studentIds: $studentIds,
            notifiable: $assignment,
            type: 'assignment',
            category: 'assignments',
            courseId: $course->id,
            title: 'New assignment published',
            message: "New assignment '{$assignment->title}' is now open in ".($course->code ?: $course->title).'.'.$dueText,
            link: route('student.courses.assignments.show', [$course->id, $assignment->id]),
            extraData: [
                'class_id' => $assignment->class_id,
                'assignment_id' => $assignment->id,
                'item_title' => $assignment->title,
            ],
        );
    }

    /**
     * Notify active enrolled students when a quiz is published.
     */
    public function sendQuizPublishedNotification(Quiz $quiz): int
    {
        if ($quiz->status !== Quiz::STATUS_PUBLISHED) {
            return 0;
        }

        $quiz->loadMissing('class.course', 'module.course', 'lesson.module.course');
        $course = $quiz->class?->course
            ?? $quiz->module?->course
            ?? $quiz->lesson?->module?->course;

        if (! $course) {
            return 0;
        }

        $studentIds = $this->activeStudentIdsForCourse($course->id, $quiz->class_id);

        return $this->createPublishedContentNotifications(
            studentIds: $studentIds,
            notifiable: $quiz,
            type: 'quiz',
            category: 'quizzes',
            courseId: $course->id,
            title: 'New quiz published',
            message: "New quiz '{$quiz->title}' is now available to take in ".($course->code ?: $course->title).'.',
            link: route('student.courses.quizzes.show', [$course->id, $quiz->id]),
            extraData: [
                'class_id' => $quiz->class_id,
                'quiz_id' => $quiz->id,
                'item_title' => $quiz->title,
            ],
        );
    }

    /**
     * Notify active enrolled students when an exam is published.
     */
    public function sendExamPublishedNotification(Exam $exam): int
    {
        if ($exam->status !== Exam::STATUS_PUBLISHED) {
            return 0;
        }

        $exam->loadMissing('course', 'class.course', 'module.course');
        $course = $exam->course
            ?? $exam->class?->course
            ?? $exam->module?->course;

        if (! $course) {
            return 0;
        }

        $studentIds = $this->activeStudentIdsForCourse($course->id, $exam->class_id);

        return $this->createPublishedContentNotifications(
            studentIds: $studentIds,
            notifiable: $exam,
            type: 'exam',
            category: 'exams',
            courseId: $course->id,
            title: 'New exam published',
            message: "New exam '{$exam->title}' has been published in ".($course->code ?: $course->title).'.',
            link: route('student.courses.exams.show', [$course->id, $exam->id]),
            extraData: [
                'class_id' => $exam->class_id,
                'exam_id' => $exam->id,
                'item_title' => $exam->title,
            ],
        );
    }

    /**
     * Unread publish notification counts and latest item title per course card category.
     *
     * @return array<string, array{count: int, latest_title: ?string}>
     */
    public function unreadCourseContentSummary(int $userId, int $courseId): array
    {
        $summary = [
            'modules' => ['count' => 0, 'latest_title' => null],
            'assignments' => ['count' => 0, 'latest_title' => null],
            'quizzes' => ['count' => 0, 'latest_title' => null],
            'exams' => ['count' => 0, 'latest_title' => null],
            'virtual_classes' => ['count' => 0, 'latest_title' => null],
        ];

        $unread = Notification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->whereIn('type', ['module', 'lesson', 'assignment', 'quiz', 'exam', 'virtual_class'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        foreach ($unread as $notification) {
            $data = is_array($notification->data) ? $notification->data : [];
            $notifCourseId = isset($data['course_id']) ? (int) $data['course_id'] : null;

            if ($notifCourseId !== $courseId) {
                continue;
            }

            $category = $this->resolveCategoryForNotification($notification->type, $data);
            if (! isset($summary[$category])) {
                continue;
            }

            $summary[$category]['count']++;
            if ($summary[$category]['latest_title'] === null) {
                $summary[$category]['latest_title'] = $data['item_title']
                    ?? $data['class_title']
                    ?? $notification->title;
            }
        }

        return $summary;
    }

    /**
     * Unread published-content counts grouped by course_id (for My Courses cards).
     *
     * @param  array<int, int>  $courseIds
     * @return array<int, int>
     */
    public function unreadCountsByCourse(int $userId, array $courseIds): array
    {
        if (empty($courseIds)) {
            return [];
        }

        $lookup = array_flip(array_map('intval', $courseIds));
        $counts = [];

        $unread = Notification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->whereIn('type', ['module', 'lesson', 'assignment', 'quiz', 'exam', 'virtual_class'])
            ->get(['type', 'data']);

        foreach ($unread as $notification) {
            $data = is_array($notification->data) ? $notification->data : [];
            $cid = isset($data['course_id']) ? (int) $data['course_id'] : 0;
            if ($cid > 0 && isset($lookup[$cid])) {
                $counts[$cid] = ($counts[$cid] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * Mark unread notifications for one course card category as read once the
     * student opens that section.
     */
    public function markCourseCategoryNotificationsRead(int $userId, int $courseId, string $category): int
    {
        $types = match ($category) {
            'modules' => ['module', 'lesson'],
            'assignments' => ['assignment'],
            'quizzes' => ['quiz'],
            'exams' => ['exam'],
            'virtual_classes' => ['virtual_class'],
            default => [],
        };

        if (empty($types)) {
            return 0;
        }

        $matchingIds = Notification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->whereIn('type', $types)
            ->get(['id', 'type', 'data'])
            ->filter(function (Notification $n) use ($courseId): bool {
                $data = is_array($n->data) ? $n->data : [];

                return isset($data['course_id']) && (int) $data['course_id'] === $courseId;
            })
            ->pluck('id')
            ->all();

        if (empty($matchingIds)) {
            return 0;
        }

        return Notification::query()
            ->whereIn('id', $matchingIds)
            ->update([
                'read_at' => now(),
                'is_read' => true,
                'status' => 'read',
            ]);
    }

    /**
     * @return Collection<int, int>
     */
    protected function activeStudentIdsForCourse(int $courseId, ?int $classId): Collection
    {
        return Enrollment::query()
            ->where('status', Enrollment::STATUS_ACTIVE)
            ->when(
                $classId,
                fn ($query) => $query->where('class_id', $classId),
                fn ($query) => $query->whereHas('class', fn ($class) => $class->where('course_id', $courseId))
            )
            ->pluck('student_id')
            ->unique()
            ->values();
    }

    /**
     * @param  Collection<int, int>  $studentIds
     * @param  array<string, mixed>  $extraData
     */
    protected function createPublishedContentNotifications(
        Collection $studentIds,
        Model $notifiable,
        string $type,
        string $category,
        int $courseId,
        string $title,
        string $message,
        string $link,
        array $extraData = []
    ): int {
        if ($studentIds->isEmpty()) {
            return 0;
        }

        $created = 0;

        DB::transaction(function () use (
            $studentIds,
            $notifiable,
            $type,
            $category,
            $courseId,
            $title,
            $message,
            $link,
            $extraData,
            &$created
        ): void {
            foreach ($studentIds as $studentId) {
                $alreadySent = Notification::query()
                    ->where('user_id', $studentId)
                    ->where('type', $type)
                    ->where('notifiable_type', $notifiable::class)
                    ->where('notifiable_id', $notifiable->getKey())
                    ->exists();

                if ($alreadySent) {
                    continue;
                }

                Notification::create([
                    'user_id' => $studentId,
                    'type' => $type,
                    'title' => $title,
                    'body' => $message,
                    'notifiable_type' => $notifiable::class,
                    'notifiable_id' => $notifiable->getKey(),
                    'data' => array_merge($extraData, [
                        'course_id' => $courseId,
                        'category' => $category,
                    ]),
                    'read_at' => null,
                    'link_url' => $link,
                    'channel' => 'in_app',
                    'status' => 'sent',
                    'is_read' => false,
                ]);

                $created++;
            }
        });

        return $created;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function resolveCategoryForNotification(string $type, array $data): string
    {
        if (! empty($data['category']) && is_string($data['category'])) {
            return $data['category'];
        }

        return match ($type) {
            'module', 'lesson' => 'modules',
            'assignment' => 'assignments',
            'quiz' => 'quizzes',
            'exam' => 'exams',
            'virtual_class' => 'virtual_classes',
            default => $type,
        };
    }

    public function sendVirtualClassNotificationWithEmail(array $userIds, string $title, string $meetingDateTime, ?string $meetingLink = null, ?string $description = null): void
    {
        $this->createBulkNotification($userIds, [
            'title' => 'New Virtual Class Scheduled',
            'message' => "Virtual session '{$title}' is scheduled for {$meetingDateTime}",
            'type' => 'virtual_class',
            'link' => $meetingLink,
            'data' => [
                'class_title' => $title,
                'meeting_time' => $meetingDateTime,
                'meeting_link' => $meetingLink,
            ],
        ]);

        foreach ($userIds as $userId) {
            $user = User::find($userId);
            if ($user && $user->email) {
                $body = "A new virtual class has been scheduled for {$meetingDateTime}.";
                if ($description) {
                    $body .= "\n\n{$description}";
                }
                if ($meetingLink) {
                    $body .= "\n\nJoin the session: {$meetingLink}";
                }
                $this->sendEmailNotification($user, [
                    'title' => 'New Virtual Session: '.$title,
                    'message' => $body,
                    'type' => 'virtual_class',
                    'link' => $meetingLink,
                ]);
            }
        }
    }
    protected function shouldSendEmailNotification(User $user, string $notificationType): bool
    {
        $preference = UserPreference::where('user_id', $user->id)
            ->where('key', "email_notifications_{$notificationType}")
            ->first();

        // Default to false if preference not set
        return $preference ? $preference->value === 'true' : false;
    }

    protected function sendEmailNotificationIfEnabled(Notification $notification): void
    {
        $user = User::find($notification->user_id);
        if (! $user) {
            return;
        }

        if ($this->shouldSendEmailNotification($user, $notification->type)) {
            $this->sendEmailNotification($user, [
                'title' => $notification->title,
                'message' => $notification->body,
                'type' => $notification->type,
                'link' => $notification->link_url,
            ]);
        }
    }

    protected function sendEmailNotification(User $user, array $data): void
    {
        try {
            Mail::to($user->email)->send(new NotificationEmail($data));
        } catch (\Exception $e) {
            // Log error but don't fail the notification
            \Log::error('Failed to send email notification', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function updateUserNotificationPreferences(int $userId, array $preferences): void
    {
        foreach ($preferences as $key => $value) {
            UserPreference::updateOrCreate(
                [
                    'user_id' => $userId,
                    'key' => $key,
                ],
                [
                    'value' => $value,
                ]
            );
        }
    }

    public function getUserNotificationPreferences(int $userId): array
    {
        $preferences = UserPreference::where('user_id', $userId)->get();
        $defaultPreferences = [
            'email_notifications_info' => true,
            'email_notifications_assignment' => true,
            'email_notifications_quiz' => true,
            'email_notifications_grade' => true,
            'email_notifications_announcement' => true,
            'email_notifications_achievement' => true,
            'email_notifications_virtual_class' => true,
        ];

        foreach ($preferences as $preference) {
            $defaultPreferences[$preference->key] = $preference->value === 'true';
        }

        return $defaultPreferences;
    }

    public function deleteNotification(Notification $notification): bool
    {
        return $notification->delete();
    }

    public function deleteOldNotifications(int $days = 30): int
    {
        $cutoffDate = now()->subDays($days);

        return Notification::where('created_at', '<', $cutoffDate)
            ->whereNotNull('read_at')
            ->delete();
    }
}
