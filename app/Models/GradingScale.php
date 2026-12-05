<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradingScale extends Model
{
    public const ROUNDING_HALF_UP = 'half_up';

    protected $fillable = [
        'name', 'code', 'passing_grade', 'decimal_places', 'rounding_mode',
        'transmutation', 'description', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'passing_grade' => 'float',
            'decimal_places' => 'integer',
            'transmutation' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function schemes(): HasMany
    {
        return $this->hasMany(GradingScheme::class);
    }

    /**
     * Optional base-percentage → transmuted-grade table.
     *
     * Each row is {"min": 90, "max": 100, "grade": 1.0}. Rows are matched
     * highest-min first so gaps never silently produce a better grade.
     *
     * @return array<int, array{min: float, max: float, grade: float}>
     */
    public function transmutationRows(): array
    {
        $rows = [];

        foreach ((array) ($this->transmutation ?? []) as $row) {
            if (! is_array($row) || ! isset($row['grade'])) {
                continue;
            }

            $rows[] = [
                'min' => (float) ($row['min'] ?? 0),
                'max' => (float) ($row['max'] ?? 100),
                'grade' => (float) $row['grade'],
            ];
        }

        usort($rows, fn ($a, $b) => $b['min'] <=> $a['min']);

        return $rows;
    }
}
