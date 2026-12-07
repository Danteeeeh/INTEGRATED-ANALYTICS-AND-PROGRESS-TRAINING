<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Throwable;

class LiveKitSetting extends Model
{
    protected $table = 'livekit_settings';

    protected $fillable = [
        'url',
        'api_key',
        'api_secret',
        'verify_token',
        'updated_by',
    ];

    protected $hidden = [
        'api_secret',
    ];

    protected function casts(): array
    {
        return [
            'api_secret' => 'encrypted',
            'verify_token' => 'boolean',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): ?self
    {
        try {
            if (! Schema::hasTable('livekit_settings')) {
                return null;
            }

            return static::query()->orderBy('id')->first();
        } catch (Throwable) {
            return null;
        }
    }

    public function hasStoredSecret(): bool
    {
        $raw = $this->getRawOriginal('api_secret');

        return is_string($raw) && trim($raw) !== '';
    }

    public function safeApiSecret(): ?string
    {
        if (! $this->hasStoredSecret()) {
            return null;
        }

        try {
            $value = $this->api_secret;

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
