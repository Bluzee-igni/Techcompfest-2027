<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only revision metadata. No timestamps beyond created_at;
 * summary holds counts only, never preference payloads or identities.
 */
class AiProfileRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'ai_user_profile_id',
        'revision',
        'batch_id',
        'algorithm_version',
        'action',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'summary' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(AiUserProfile::class, 'ai_user_profile_id');
    }
}
