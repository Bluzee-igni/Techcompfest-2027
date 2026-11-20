<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Region extends Model
{
    use HasFactory;

    protected $table = 'regions';

    protected $primaryKey = 'adm4_code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'adm4_code',
        'village_name',
        'district_name',
        'city_name',
        'province_name',
    ];

    public function weatherSnapshots(): HasMany
    {
        return $this->hasMany(WeatherSnapshot::class, 'region_code', 'adm4_code');
    }
}
