<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComfortProfile extends Model
{
    use HasFactory;

    protected $table = 'comfort_profiles';

    protected $fillable = [
        'user_id',
        'trigger_preferences',
        'other_trigger_note',
        'fit_preferences',
        'notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger_preferences' => 'array',
            'fit_preferences' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
