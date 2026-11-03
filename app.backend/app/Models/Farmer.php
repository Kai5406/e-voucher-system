<?php

namespace App\Models;

use App\Enums\PhoneOwnership;
use App\Enums\SmsLanguage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'client_reference',
    'farmer_code',
    'group_id',
    'ta_id',
    'gvh_id',
    'village_id',
    'section_id',
    'full_name',
    'national_id',
    'phone',
    'phone_belongs_to',
    'phone_owner_name',
    'phone_well_formed',
    'language',
    'gender',
    'age',
    'household_size',
    'farm_size_ha',
    'disability_status',
    'thumb_ref',
    'biometric_ref',
    'office_role',
    'gps_lat',
    'gps_lng',
    // The photograph's path, size and hash. The bytes are on the `local`
    // disk and never in this table; see FarmerPhotoService.
    'photo_path',
    'photo_captured_at',
    'photo_bytes',
    'photo_sha256',
    'validation_status',
    'validation_note',
    'validated_by_id',
    'registered_by_id',
])]
class Farmer extends Model
{
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'language' => SmsLanguage::class,
            'phone_belongs_to' => PhoneOwnership::class,
            'phone_well_formed' => 'boolean',
            'age' => 'integer',
            'household_size' => 'integer',
            'farm_size_ha' => 'float',
            'gps_lat' => 'float',
            'gps_lng' => 'float',
            'photo_captured_at' => 'datetime',
            'roster_checked_at' => 'datetime',
            'photo_bytes' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The stored fingerprint templates.
     *
     * Not eager loaded anywhere by default, and the model hides the template
     * column, so a farmer serialised for any other purpose cannot carry
     * somebody's biometrics with it.
     */
    public function fingerprints(): HasMany
    {
        return $this->hasMany(FarmerFingerprint::class);
    }

    /**
     * The line of PMU's beneficiary list this person was matched to, if any.
     * None is a real answer: somebody verified in the field who is not on
     * the list, waiting for SAPP to decide.
     */
    public function rosterEntry(): HasOne
    {
        return $this->hasOne(RosterEntry::class);
    }

    /**
     * The language this farmer is texted in: their own if one was set, else
     * the group's, else English. A farmer with no group and no preference is
     * the only way to land on the fallback.
     */
    public function smsLanguage(): SmsLanguage
    {
        return $this->language
            ?? $this->group?->language
            ?? SmsLanguage::fallback();
    }

    public function traditionalAuthority(): BelongsTo
    {
        return $this->belongsTo(TraditionalAuthority::class, 'ta_id');
    }

    public function groupVillageHead(): BelongsTo
    {
        return $this->belongsTo(GroupVillageHead::class, 'gvh_id');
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

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }
}
