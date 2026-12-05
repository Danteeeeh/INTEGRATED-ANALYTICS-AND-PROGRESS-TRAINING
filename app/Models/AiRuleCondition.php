<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRuleCondition extends Model
{
    protected $fillable = [
        'rule_id',
        'field',
        'operator',
        'value',
        'value2',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'value2' => 'float',
            'sort_order' => 'integer',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AiRule::class, 'rule_id');
    }
}
