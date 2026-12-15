<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAdaptiveWeight extends Model
{
    protected $table = 'user_adaptive_weights';

    protected $fillable = [
        'user_id',
        'attribute_type',
        'attribute_value',
        'weight',
        'positive_count',
        'negative_count',
        'consecutive_negative_count',
        'last_interacted_at',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'float',
            'positive_count' => 'integer',
            'negative_count' => 'integer',
            'consecutive_negative_count' => 'integer',
            'last_interacted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
