<?php

namespace App\Models;

use App\Enums\SmsLanguage;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'client_reference',
    'group_code',
    'name',
    'type',
    'language',
    'district_id',
    'epa_id',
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
    use BelongsToTenant, HasFactory, HasUuids;

    /**
     * The offices a group has, in the order they are shown.
     *
     * One farmer per role per group — enforced at the request layer so a role
     * can be moved between members without a swap dance in the database.
     *
     * @var list<string>
     */
    public const OFFICE_ROLES = ['CHAIRPERSON', 'SECRETARY', 'TREASURER'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'language' => SmsLanguage::class,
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

    public function epa(): BelongsTo
    {
        return $this->belongsTo(ExtensionPlanningArea::class, 'epa_id');
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_id');
    }

    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by_id');
    }

    /**
     * The members who hold an office — at most three, one per role.
     *
     * Its own relation rather than a filter over `farmers` so a group listing
     * can eager-load leadership without dragging every member of every group
     * into memory to find the three that matter.
     */
    public function officeBearers(): HasMany
    {
        return $this->hasMany(Farmer::class)->whereNotNull('office_role');
    }

    public function farmers(): HasMany
    {
        return $this->hasMany(Farmer::class);
    }
}
