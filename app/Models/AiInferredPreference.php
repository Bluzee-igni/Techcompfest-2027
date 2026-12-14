<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiInferredPreference extends Model
{
    protected $fillable = [
        'ai_user_profile_id',
        'attribute_type',
        'attribute_value',
        'weather_bucket',
        'activity_bucket',
        'direction',
        'confidence_tier',
        'positive_count',
        'negative_count',
        'consecutive_negative_count',
        'positive_ratio',
        'negative_ratio',
        'total_evidence',
        'source',
        'status',
        'algorithm_version',
        'taxonomy_version',
        'batch_id',
        'last_evidence_at',
        'status_since',
    ];

    protected function casts(): array
    {
        return [
            'positive_count' => 'integer',
            'negative_count' => 'integer',
            'consecutive_negative_count' => 'integer',
            'total_evidence' => 'integer',
            'positive_ratio' => 'float',
            'negative_ratio' => 'float',
            'last_evidence_at' => 'datetime',
            'status_since' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AiUserProfile::class, 'ai_user_profile_id');
    }
}
