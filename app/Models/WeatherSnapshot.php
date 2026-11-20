<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WeatherSnapshot extends Model
{
    use HasFactory;

    protected $table = 'weather_snapshots';

    protected $fillable = [
        'region_code',
        'temperature',
        'humidity',
        'weather_desc',
        'wind_speed',
        'analysis_date',
        'forecast_time',
        'fetched_at',
        'raw_payload',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'temperature' => 'float',
            'humidity' => 'integer',
            'wind_speed' => 'float',
            'analysis_date' => 'datetime',
            'forecast_time' => 'datetime',
            'fetched_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code', 'adm4_code');
    }

    public function outfits(): HasMany
    {
        return $this->hasMany(Outfit::class);
    }
}
