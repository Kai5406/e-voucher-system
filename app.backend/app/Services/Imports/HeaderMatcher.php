<?php

namespace App\Services\Imports;

/**
 * Fuzzy header matching: lower-case, strip everything but letters and digits,
 * then compare against aliases. `FO Code`, `focode` and `FO_CODE ` all match.
 *
 * Ported from the FISP 2026/27 redemption system, trimmed to the columns this
 * programme reads. The long alias lists are not over-engineering — they are
 * the accumulated spellings of real Ministry spreadsheets, and every one was
 * added because a file arrived with it.
 *
 * The rule when adding: an alias must be unambiguous across every type we
 * import. `serial` alone is deliberately NOT an alias of `beneficiary_serial`,
 * because an FO sheet uses it for the FO's own serial.
 */
final class HeaderMatcher
{
    /**
     * @var array<string, list<string>>
     */
    public const ALIASES = [
        'add' => ['add', 'addname', 'agriculturaldevelopmentdivision', 'agriculturaldevelopmentdivisionname'],
        'district' => ['dao', 'daoname', 'district', 'districtname', 'districtagricultureoffice'],
        'epa' => ['epa', 'epaname', 'extensionplanningarea', 'extensionplanningareaname'],
        'section' => ['section', 'sectionname'],
        'village' => ['gazettedvillage', 'village', 'villagename', 'gazettedvillagename'],
        'organisation' => ['nameoffarmerorganisationorcooperative', 'farmerorganisation', 'fo', 'fos', 'nameoffo', 'nameoffos', 'foname', 'fosname', 'organisation', 'organisationname', 'cooperative', 'group', 'groupname', 'nameofgroup'],
        'organisation_code' => ['organisationid', 'organisationcode', 'orgid', 'orgcode', 'focode', 'foid', 'foscode', 'fosid', 'fono', 'fonumber', 'fosno', 'fosnumber', 'serialnumberfos', 'serialnumberfo', 'serialnofos', 'serialnofo', 'serialfos', 'serialfo', 'foserialcode', 'fosserialcode', 'groupserialcode', 'foserialnumber', 'foserialno', 'foserial', 'fosserialnumber', 'fosserialno', 'fosserial', 'groupserial', 'groupserialnumber', 'groupserialno', 'serialnumbergroup', 'groupno', 'groupnumber', 'groupcode', 'groupid'],
        'full_name' => ['fullnameofmember', 'fullname', 'membername', 'name', 'beneficiaryname', 'nameofbeneficiary', 'beneficiaryfullname', 'beneficiary'],
        'gender' => ['gendermf', 'gender', 'sex'],
        'national_id' => ['nationalid', 'nid', 'nationalidnumber', 'idnumber'],
        'phone' => ['phonenumber', 'phone', 'mobile', 'cell', 'organisationphone'],
        'date_of_birth' => ['dateofbirth', 'dob', 'birthdate'],
        /*
         * The per-beneficiary serial. PMU's 2026-10-23 template heads this
         * column "Voucher / Serial No.", which is why `voucher` spellings are
         * aliases here — but note what the column actually is: a membership
         * number inside one FO, restarting at 0001 in every FO. It is NOT a
         * voucher code. See the beneficiary_roster migration.
         */
        'beneficiary_serial' => ['beneficiaryserialnumber', 'beneficiaryserialno', 'beneficiaryserial', 'beneficiaryserialcode', 'beneficiarynumber', 'beneficiaryno', 'voucherserialno', 'voucherserialnumber', 'voucherserial', 'vouchernoserialno', 'voucherno', 'vouchernumber', 'vouchercode'],
        'membership_role' => ['membershiprole', 'role', 'position', 'membertype', 'foleader', 'fosleader', 'groupleader', 'leader', 'leadership', 'foleadership', 'leadershipposition', 'foposition', 'fosposition', 'positioninfo', 'positioninfos', 'positioningroup', 'leaderrole', 'designation'],
        'disability' => ['disability', 'disabilitystatus', 'pwd'],
        'date_registered' => ['dateregistered', 'registrationdate', 'dateofregistration', 'registeredon'],
    ];

    public static function key(string $header): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim($header))) ?? '';
    }

    public static function fieldFor(string $key): ?string
    {
        foreach (self::ALIASES as $field => $aliases) {
            if (in_array($key, $aliases, true)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Map a row's keys to canonical field names where an alias matches. The
     * original keys are kept too, so a parser can still reach a column that
     * has no alias.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function canonicalise(array $row): array
    {
        $out = [];

        foreach ($row as $key => $value) {
            $canonical = self::fieldFor($key);

            if ($canonical !== null && ! array_key_exists($canonical, $out)) {
                $out[$canonical] = $value;
            }

            $out[$key] = $value;
        }

        return $out;
    }

    /**
     * Canonical fields present in a header list.
     *
     * @param  list<string>  $headers
     * @return list<string>
     */
    public static function fieldsIn(array $headers): array
    {
        $fields = [];

        foreach ($headers as $header) {
            $field = self::fieldFor(self::key($header));

            if ($field !== null) {
                $fields[] = $field;
            }
        }

        return array_values(array_unique($fields));
    }
}
