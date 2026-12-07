<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AiChatbotKnowledge extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'ai_chatbot_knowledge';

    public const CATEGORIES = [
        'general' => 'General & School Info',
        'lms_guide' => 'LMS Usage Guide',
        'academic_policy' => 'Academic Policy',
        'course_material' => 'Course Material / Reviewer',
        'study_skills' => 'Study Tips & Coaching',
        'faq' => 'Frequently Asked Questions',
    ];

    protected $fillable = [
        'course_id',
        'category',
        'title',
        'content',
        'keywords',
        'priority',
        'is_active',
        'hit_count',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'is_active' => 'boolean',
            'hit_count' => 'integer',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst(str_replace('_', ' ', (string) $this->category));
    }
}
