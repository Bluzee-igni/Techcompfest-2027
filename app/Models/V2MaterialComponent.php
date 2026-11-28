<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class V2MaterialComponent extends Model
{
    protected $table = 'v2_material_components';

    protected $fillable = [
        'v2_material_section_id',
        'canonical_material',
        'material_class',
        'percentage',
        'base_fiber',
        'sourcing_modifier',
        'treatment_modifier',
        'fiber_variant_modifier',
        'taxonomy_status',
        'decomposition_status',
        'source_text',
        'provenance',
    ];

    protected function casts(): array
    {
        return [
            'percentage' => 'float',
            'provenance' => 'array',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(V2MaterialSection::class, 'v2_material_section_id');
    }
}
