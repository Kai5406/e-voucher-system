<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Office bearers are members, not strings on the group.
 *
 * The group table has been carrying twelve columns describing three people —
 * name, national ID, phone and biometric ref for the chairperson, secretary and
 * treasurer — while `farmers.office_role` described the same three people
 * again. Nothing joined the two. The consequence showed up the moment anyone
 * looked at the farmer register: a group's leaders were not in it, because
 * typing a name onto a group never created a beneficiary.
 *
 * That was the direction the office_role migration already set out
 * (2026_06_07_214339): "leadership of a farmer group should be designated from
 * its members, not stored as detached strings on the group." It kept these
 * columns for the leader who is not a registered member yet. In practice every
 * office bearer is a beneficiary, and keeping both meant one person entered
 * twice with no link between the copies.
 *
 * So the strings go. Leadership is now exactly one thing: a member with an
 * `office_role`. A group with no treasurer yet is reported as incomplete rather
 * than being blocked at creation, which is also closer to how a group is
 * actually formed — the officer registers the members and designates the
 * bearers from among them.
 *
 * Irreversible in the sense that matters: `down()` restores the columns but not
 * their contents. It is written for a rollback on a system where these have
 * never been populated, which is the case here.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const ROLES = ['chairperson', 'secretary', 'treasurer'];

    /** @var list<string> */
    private const ATTRIBUTES = ['name', 'national_id', 'phone', 'biometric_ref'];

    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->dropColumn($this->columns());
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table): void {
            foreach (self::ROLES as $role) {
                $table->string($role.'_name')->nullable();
                $table->string($role.'_national_id')->nullable();
                $table->string($role.'_phone')->nullable();
                $table->string($role.'_biometric_ref')->nullable();
            }
        });
    }

    /**
     * @return list<string>
     */
    private function columns(): array
    {
        $columns = [];
        foreach (self::ROLES as $role) {
            foreach (self::ATTRIBUTES as $attribute) {
                $columns[] = $role.'_'.$attribute;
            }
        }

        return $columns;
    }
};
