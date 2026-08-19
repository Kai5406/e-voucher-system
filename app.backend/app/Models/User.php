<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'phone', 'password', 'user_type'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable;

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
        ];
    }
}
