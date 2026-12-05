<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRuleConfigurationHistory extends Model
{
    protected $table = 'ai_rule_configuration_history';

    protected $fillable = [
        'rule_id',
        'user_id',
        'action',
        'changes',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AiRule::class, 'rule_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
