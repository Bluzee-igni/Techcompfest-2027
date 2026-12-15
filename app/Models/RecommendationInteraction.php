<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecommendationInteraction extends Model
{
    public const TYPES = [
        'selected',
        'replaced',
        'rejected',
        'liked',
        'disliked',
    ];

    protected $table = 'recommendation_interactions';

    protected $fillable = [
        'user_id',
        'event_id',
        'catalog_version',
        'interaction_type',
        'outfit_id',
        'item_identifier',
        'replacement_item_identifier',
        'outfit_type',
        'context_snapshot',
        'attribute_snapshot',
        'replacement_attribute_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'context_snapshot' => 'array',
            'attribute_snapshot' => 'array',
            'replacement_attribute_snapshot' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function outfit(): BelongsTo
    {
        return $this->belongsTo(Outfit::class);
    }
}
