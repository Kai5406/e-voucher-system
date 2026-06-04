<?php

namespace App\Services;

use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GroupService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $registeredBy = null): Group
    {
        return DB::transaction(function () use ($data, $registeredBy): Group {
            $group = new Group;
            $group->fill($data);
            $group->group_code = $this->generateUniqueGroupCode();
            $group->status = $data['status'] ?? 'ACTIVE';
            $group->max_members = $data['max_members'] ?? 25;
            if ($registeredBy !== null) {
                $group->registered_by_id = $registeredBy->getKey();
            }
            $group->save();

            return $group;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Group $group, array $data): Group
    {
        return DB::transaction(function () use ($group, $data): Group {
            $group->fill($data);
            $group->save();

            return $group;
        });
    }

    public function delete(Group $group): void
    {
        $group->delete();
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
