<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingScheme extends Model
{
    public const WW = 'ww';

    public const PT = 'pt';

    public const QA = 'qa';

    public const COMPONENTS = [
        self::WW => ['label' => 'Written Works', 'short' => 'WW'],
        self::PT => ['label' => 'Performance Tasks', 'short' => 'PT'],
        self::QA => ['label' => 'Quarterly Assessment', 'short' => 'QA'],
    ];

    public const POLICY_INCOMPLETE = 'incomplete';

    public const POLICY_ZERO = 'zero';

    public const POLICY_EXCLUDE = 'exclude';

    public const MISSING_POLICIES = [
        self::POLICY_INCOMPLETE,
        self::POLICY_ZERO,
        self::POLICY_EXCLUDE,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUPERSEDED = 'superseded';

    protected $fillable = [
        'class_id', 'academic_period_id', 'version',
        'ww_weight', 'pt_weight', 'qa_weight',
        'grading_scale_id', 'missing_score_policy', 'decimal_places',
        'status', 'effective_at', 'created_by', 'approved_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'ww_weight' => 'float',
            'pt_weight' => 'float',
            'qa_weight' => 'float',
            'decimal_places' => 'integer',
            'effective_at' => 'datetime',
        ];
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassModel::class, 'class_id');
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class, 'grading_scale_id');
    }

    public function gradeSheets(): HasMany
    {
        return $this->hasMany(GradeSheet::class);
    }

    /** @return array<string, float> */
    public function weights(): array
    {
        return [
            self::WW => round((float) $this->ww_weight, 2),
            self::PT => round((float) $this->pt_weight, 2),
            self::QA => round((float) $this->qa_weight, 2),
        ];
    }

    public function totalWeight(): float
    {
        return round(array_sum($this->weights()), 2);
    }

    public function isValid(): bool
    {
        return abs($this->totalWeight() - 100.0) < 0.001;
    }

    public function validationMessage(): ?string
    {
        if ($this->isValid()) {
            return null;
        }

        return sprintf(
            'WW, PT and QA weights total %s%%. They must add up to exactly 100%%.',
            number_format($this->totalWeight(), 2)
        );
    }

    /**
     * Resolve which WW/PT/QA bucket a GradeItem belongs to.
     *
     * Explicit grade_items.component always wins. Otherwise the existing LMS
     * item type is mapped without changing the source record:
     * exam → QA; project/participation/attendance → PT; everything else → WW.
     */
    public static function componentForItem(GradeItem $item): string
    {
        $explicit = strtolower((string) $item->component);

        if (isset(self::COMPONENTS[$explicit])) {
            return $explicit;
        }

        return match ($item->item_type) {
            GradeItem::TYPE_EXAM => self::QA,
            GradeItem::TYPE_PROJECT,
            GradeItem::TYPE_PARTICIPATION,
            GradeItem::TYPE_ATTENDANCE => self::PT,
            default => self::WW,
        };
    }

    public function componentLabel(string $component): string
    {
        return self::COMPONENTS[$component]['label'] ?? ucfirst($component);
    }
}
