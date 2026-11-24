<?php

namespace App\Services;

use App\Enums\SmsLanguage;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GroupService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $registeredBy = null): Group
    {
        $reference = $data['client_reference'] ?? null;

        try {
            return DB::transaction(function () use ($data, $registeredBy): Group {
                $group = new Group;
                $group->fill($data);
                // The FO code typed on the form (e.g. BLK007), else a generated one.
                $group->group_code = filled($data['group_code'] ?? null)
                    ? (string) $data['group_code']
                    : $this->generateUniqueGroupCode();
                $group->status = $data['status'] ?? 'ACTIVE';
                // Null: no member limit (PMU, November 2026: group size is open).
                $group->max_members = $data['max_members'] ?? null;
                $group->language = $data['language'] ?? SmsLanguage::defaultForBeneficiaries();
                $group->validation_status = 'PENDING';
                if ($registeredBy !== null) {
                    $group->registered_by_id = $registeredBy->getKey();
                }
                $group->save();

                Auditor::log('group.created', $group, ['name' => $group->name], $registeredBy);

                return $group;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two retries of the same offline capture raced past the replay
            // check in StoreGroupRequest. The unique index on client_reference
            // decided which one wins; return the winner's row instead of
            // failing the loser. See FarmerService::create.
            $existing = $reference === null
                ? null
                : Group::query()->where('client_reference', $reference)->first();

            if ($existing === null) {
                throw $e;
            }

            return $existing;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Group $group, array $data): Group
    {
        return DB::transaction(function () use ($group, $data): Group {
            Auditor::track($group);
            // A blank code on edit means "leave it as it is", never "remove it".
            if (blank($data['group_code'] ?? null)) {
                unset($data['group_code']);
            }
            $group->fill($data);
            $group->save();

            Auditor::logChange('group.updated', $group);

            return $group;
        });
    }

    /**
     * Officer-driven group validation. Stakeholder requirement: a group is
     * "confirmed" by an officer before it counts as constituted. Validation
     * is one-way (PENDING → VALIDATED); de-validation isn't a flow we expose.
     */
    public function validateGroup(Group $group, User $approver, ?string $note = null): Group
    {
        return DB::transaction(function () use ($group, $approver, $note): Group {
            $group->validation_status = 'VALIDATED';
            $group->validated_at = now();
            $group->validated_by_id = $approver->getKey();
            $group->validation_note = $note;
            $group->save();

            Auditor::log('group.validated', $group, [
                'note' => $note,
            ], $approver);

            return $group;
        });
    }

    public function delete(Group $group): void
    {
        $label = $group->name;
        $group->delete();
        Auditor::log('group.deleted', subject: null, meta: ['name' => $label]);
    }

    /**
     * Readable, collision-checked code. Format: `GR-XXXXXX` (uppercase alphanumeric).
     */
    private function generateUniqueGroupCode(): string
    {
        do {
            $code = 'GR-'.strtoupper(Str::random(6));
        } while (Group::where('group_code', $code)->exists());

        return $code;
    }
}
