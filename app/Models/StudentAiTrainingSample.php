<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAiTrainingSample extends Model
{
    use HasFactory;

    public const SOURCE_SELF_CHECKIN = 'self_checkin';

    public const SOURCE_QUIZ = 'quiz';

    public const SOURCE_EXAM = 'exam';

    public const SOURCE_ASSIGNMENT = 'assignment';

    protected $fillable = [
        'student_id',
        'course_id',
        'source',
        'quiz_score',
        'assignment_rate',
        'lesson_progress',
        'study_streak',
        'attendance_rate',
        'study_hours',
        'outcome_label',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quiz_score' => 'float',
            'assignment_rate' => 'float',
            'lesson_progress' => 'float',
            'study_streak' => 'integer',
            'attendance_rate' => 'float',
            'study_hours' => 'float',
            'outcome_label' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
