<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAiModel extends Model
{
    use HasFactory;

    /**
     * The only engine the current trainer uses. No weights are fitted and no
     * model is trained; readiness is evaluated from a fixed rule book.
     */
    public const MODEL_RULE_BASED = 'rule_based';

    /** @deprecated Kept so profiles created by the retired ML experiment still load. */
    public const MODEL_LOGISTIC_REGRESSION = 'logistic_regression';

    protected $fillable = [
        'student_id',
        'model_type',
        'epochs',
        'learning_rate',
        'accuracy',
        'final_loss',
        'samples_count',
        'real_samples_count',
        'weights',
        'loss_history',
        'study_preferences',
        'last_trained_at',
    ];

    protected function casts(): array
    {
        return [
            'epochs' => 'integer',
            'learning_rate' => 'float',
            'accuracy' => 'float',
            'final_loss' => 'float',
            'samples_count' => 'integer',
            'real_samples_count' => 'integer',
            'weights' => 'array',
            'loss_history' => 'array',
            'study_preferences' => 'array',
            'last_trained_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function isCalibrated(): bool
    {
        return $this->last_trained_at !== null;
    }

    public function engineLabel(): string
    {
        return 'Rule-based (deterministic)';
    }
}
