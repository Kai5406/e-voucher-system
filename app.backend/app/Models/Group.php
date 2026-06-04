<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'group_code',
    'name',
    'type',
    'district',
    'epa',
    'section',
    'leader_name',
    'leader_national_id',
    'leader_phone',
    'leader_thumb_ref',
    'gps_lat',
    'gps_lng',
    'status',
    'max_members',
    'registered_by_id',
])]
class Group extends Model
{
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gps_lat' => 'float',
            'gps_lng' => 'float',
            'max_members' => 'integer',
        ];
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_id');
    }

    public function farmers(): HasMany
    {
        return $this->hasMany(Farmer::class);
    }
}
