<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'action',
    'outcome',
    'module',
    'actor_id',
    'session_id',
    'actor_role',
    'subject_type',
    'subject_id',
    'subject_label',
    'meta',
    'ip',
    'user_agent',
    // Written by the Auditor rather than left to the column's
    // `useCurrent()` default, which Postgres renders in the SESSION
    // timezone while Laravel writes everything else in UTC. Without this
    // entry the Auditor's value is silently dropped and the database default
    // wins - which is exactly the bug it is there to prevent.
    'created_at',
])]
class AuditEvent extends Model
{
    use BelongsToTenant, HasUuids;

    public const OUTCOME_SUCCESS = 'success';

    public const OUTCOME_FAILURE = 'failure';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
