<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class V2MaterialSection extends Model
{
    protected $table = 'v2_material_sections';

    protected $fillable = [
        'v2_product_id',
        'section_id',
        'section_name',
        'section_role',
        'contact_likelihood',
        'composition_total',
        'composition_completeness',
        'verification_status',
        'source_text',
        'provenance',
    ];

    protected function casts(): array
    {
        return [
            'composition_total' => 'float',
            'provenance' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(V2Product::class, 'v2_product_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(V2MaterialComponent::class, 'v2_material_section_id')->orderBy('id');
    }
}
