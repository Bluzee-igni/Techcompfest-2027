<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    use HasFactory;

    protected $table = 'materials';

    protected $fillable = [
        'name',
        'composition',
        'texture',
        'weight_class',
        'breathability_note',
        'care_notes',
        'image_url',
        'image_attribution',
        'description',
        'source_conflict_note',
        'source_url',
        'source_checked_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_checked_at' => 'date',
        ];
    }

    public function garments(): HasMany
    {
        return $this->hasMany(Garment::class);
    }
}
