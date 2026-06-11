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
    'district_id',
    'village_id',
    'section_id',
    'chairperson_name', 'chairperson_national_id', 'chairperson_phone', 'chairperson_biometric_ref',
    'secretary_name', 'secretary_national_id', 'secretary_phone', 'secretary_biometric_ref',
    'treasurer_name', 'treasurer_national_id', 'treasurer_phone', 'treasurer_biometric_ref',
    'gps_lat',
    'gps_lng',
    'status',
    'max_members',
    'validation_status',
    'validated_at',
    'validated_by_id',
    'validation_note',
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
            'validated_at' => 'datetime',
        ];
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_id');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by_id');
    }

    public function farmers(): HasMany
    {
        return $this->hasMany(Farmer::class);
    }
}
