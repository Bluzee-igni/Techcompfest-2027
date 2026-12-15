<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiUserProfile extends Model
{
    protected $fillable = [
        'user_id',
        'schema_version',
        'inference_algorithm_version',
        'last_inference_at',
        'revision',
        'last_batch_id',
    ];

    protected function casts(): array
    {
        return [
            'last_inference_at' => 'datetime',
            'revision' => 'integer',
            'schema_version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inferredPreferences(): HasMany
    {
        return $this->hasMany(AiInferredPreference::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(AiProfileRevision::class);
    }
}
