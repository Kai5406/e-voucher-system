<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Tenancy\Tenancy;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'phone', 'password', 'user_type', 'working_district_id'])]
// The authenticator secret is a credential: anybody holding it can mint
// valid codes for this account forever. It must never reach an API response
// — not even the owner's own profile, which is why it is hidden here rather
// than left to each resource to remember. The recovery codes are the same
// thing in a different shape, and are shown exactly once at the moment they
// are generated.
#[Hidden(['password', 'remember_token', 'totp_secret', 'totp_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable;

    /**
     * A user made inside an office joins that office. Made with no office
     * (a seeder, a command), they join none until someone adds them.
     */
    protected static function booted(): void
    {
        static::created(function (User $user): void {
            if (Tenancy::id() !== null) {
                $user->tenants()->syncWithoutDetaching([Tenancy::id()]);
            }
        });
    }

    /** The offices this person can work in. */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_user')->withTimestamps();
    }

    /**
     * People in the current office. Users are shared between offices, so
     * they have no automatic filter: every list of people uses this.
     */
    public function scopeInCurrentOffice(Builder $query): Builder
    {
        return Tenancy::id() === null
            ? $query
            : $query->whereHas('tenants', fn (Builder $q) => $q->whereKey(Tenancy::id()));
    }

    public function worksIn(string $tenantId): bool
    {
        return $this->tenants()->whereKey($tenantId)->exists();
    }

    /**
     * What kind of person this account is for. Independent of roles &
     * permissions — those control what the user can DO; user_type
     * classifies what they ARE.
     *
     * INTERNAL  — programme staff (admin, officer, M&E, support).
     * DEALER    — agro-dealer; linkable to exactly one AgroDealer row.
     * FARMER    — beneficiary; reserved (no logins yet).
     * EXTERNAL  — partner / auditor / donor with view-only access.
     */
    public const TYPE_INTERNAL = 'INTERNAL';

    public const TYPE_DEALER = 'DEALER';

    public const TYPE_FARMER = 'FARMER';

    public const TYPE_EXTERNAL = 'EXTERNAL';

    /** @return list<string> */
    public static function userTypes(): array
    {
        return [self::TYPE_INTERNAL, self::TYPE_DEALER, self::TYPE_FARMER, self::TYPE_EXTERNAL];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'device_bound_at' => 'datetime',
            'password' => 'hashed',

            // Encrypted, not hashed, because both sides have to derive the
            // same six digits from it. That protects a database dump on its
            // own; anybody holding the dump AND the APP_KEY can mint codes,
            // exactly as they could already mint sessions.
            'totp_secret' => 'encrypted',
            'totp_confirmed_at' => 'datetime',
            'totp_last_used_step' => 'integer',
            'totp_recovery_codes' => 'encrypted:array',
        ];
    }

    /**
     * The district a field officer works in. Set on the web console; the
     * handset follows it and cannot change it.
     *
     * @return BelongsTo<District, $this>
     */
    public function workingDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'working_district_id');
    }
}
