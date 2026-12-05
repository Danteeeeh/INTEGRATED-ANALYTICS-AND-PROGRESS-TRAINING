<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A school rule evaluated by the deterministic rule engine.
 *
 * A rule never learns anything: it compares recorded LMS values with the
 * thresholds an administrator published, in priority order, and explains every
 * decision it makes.
 */
class AiRule extends Model
{
    use SoftDeletes;

    public const CATEGORY_ACADEMIC = 'academic_performance';

    public const CATEGORY_ATTENDANCE = 'attendance_monitoring';

    public const CATEGORY_ASSIGNMENTS = 'assignment_completion';

    public const CATEGORY_RISK = 'academic_risk';

    public const CATEGORY_RECOMMENDATION = 'performance_recommendation';

    public const CATEGORY_GENERAL = 'general';

    public const CATEGORY_LABELS = [
        self::CATEGORY_ACADEMIC => 'Academic performance',
        self::CATEGORY_ATTENDANCE => 'Attendance monitoring',
        self::CATEGORY_ASSIGNMENTS => 'Assignment completion',
        self::CATEGORY_RISK => 'Academic risk classification',
        self::CATEGORY_RECOMMENDATION => 'Performance recommendation',
        self::CATEGORY_GENERAL => 'General',
    ];

    public const ACTION_FLAG = 'flag';

    public const ACTION_RISK = 'risk';

    public const ACTION_RECOMMENDATION = 'recommendation';

    public const ACTION_CLASSIFICATION = 'classification';

    public const ACTION_LABELS = [
        self::ACTION_FLAG => 'Flag for review',
        self::ACTION_RISK => 'Risk classification',
        self::ACTION_RECOMMENDATION => 'Recommendation',
        self::ACTION_CLASSIFICATION => 'Classification label',
    ];

    public const LOGIC_AND = 'AND';

    public const LOGIC_OR = 'OR';

    public const LOGIC_LABELS = [
        self::LOGIC_AND => 'All conditions (AND)',
        self::LOGIC_OR => 'Any condition (OR)',
    ];

    protected $fillable = [
        'name',
        'code',
        'description',
        'category',
        'logic_operator',
        'priority',
        'enabled',
        'action_type',
        'outcome_label',
        'outcome_message',
        'recommendation',
        'conflict_group',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(AiRuleCondition::class, 'rule_id')->orderBy('sort_order')->orderBy('id');
    }

    public function evaluationResults(): HasMany
    {
        return $this->hasMany(AiRuleEvaluationResult::class, 'rule_id');
    }

    public function configurationHistory(): HasMany
    {
        return $this->hasMany(AiRuleConfigurationHistory::class, 'rule_id')->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORY_LABELS[$this->category] ?? ucfirst(str_replace('_', ' ', (string) $this->category));
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action_type] ?? ucfirst(str_replace('_', ' ', (string) $this->action_type));
    }

    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }
}
