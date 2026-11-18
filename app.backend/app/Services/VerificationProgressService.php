<?php

namespace App\Services;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How the verification exercise stands, district by district.
 *
 * Two sides, kept apart because they answer different questions:
 *
 *  - **The PMU list**: how many lines each district has, and how many have
 *    been found (a verified person bound to the line). That is coverage.
 *  - **The field**: how many people were verified in each district, and of
 *    those, how many met their line, how many still wait to be checked
 *    against the list, how many were found not on it, and whether their
 *    fingers and photo are on file. That is quality.
 *
 * A handful of grouped queries, not a loop over districts: the dashboard is
 * opened often, and the tables are tens of thousands of rows.
 */
class VerificationProgressService
{
    public function __construct(private readonly BiometricService $biometrics) {}

    /**
     * @return array{
     *     districts: list<array<string, int|string|null>>,
     *     totals: array<string, int>,
     *     daily: list<array{date: string, count: int}>,
     *     fingers_required: int
     * }
     */
    public function summary(int $days = 14): array
    {
        $required = $this->biometrics->requiredFingers();
        $today = Carbon::now()->startOfDay();

        $list = Tenancy::table('beneficiary_roster')
            ->selectRaw('district_id')
            ->selectRaw("SUM(CASE WHEN match_state <> 'DISCARDED' THEN 1 ELSE 0 END) AS list_lines")
            ->selectRaw("SUM(CASE WHEN match_state = 'MATCHED' THEN 1 ELSE 0 END) AS list_found")
            ->groupBy('district_id')
            ->get()
            ->keyBy('district_id');

        $fingers = Tenancy::table('farmer_fingerprints')
            ->selectRaw('farmer_id, COUNT(DISTINCT finger) AS n')
            ->groupBy('farmer_id');

        $field = Tenancy::table('farmers')
            ->join('groups', 'groups.id', '=', 'farmers.group_id')
            ->leftJoin('beneficiary_roster', 'beneficiary_roster.farmer_id', '=', 'farmers.id')
            ->leftJoinSub($fingers, 'fp', 'fp.farmer_id', '=', 'farmers.id')
            ->selectRaw('groups.district_id AS district_id')
            ->selectRaw('COUNT(DISTINCT farmers.id) AS verified')
            ->selectRaw('SUM(CASE WHEN beneficiary_roster.id IS NOT NULL THEN 1 ELSE 0 END) AS on_list')
            ->selectRaw('SUM(CASE WHEN beneficiary_roster.id IS NULL AND farmers.roster_checked_at IS NULL THEN 1 ELSE 0 END) AS to_check')
            ->selectRaw('SUM(CASE WHEN beneficiary_roster.id IS NULL AND farmers.roster_checked_at IS NOT NULL THEN 1 ELSE 0 END) AS not_on_list')
            ->selectRaw('SUM(CASE WHEN COALESCE(fp.n, 0) >= ? THEN 1 ELSE 0 END) AS fingers_complete', [$required])
            ->selectRaw('SUM(CASE WHEN fp.n IS NULL THEN 1 ELSE 0 END) AS fingers_none')
            ->selectRaw('SUM(CASE WHEN farmers.photo_path IS NULL THEN 1 ELSE 0 END) AS no_photo')
            ->selectRaw('SUM(CASE WHEN farmers.created_at >= ? THEN 1 ELSE 0 END) AS today', [$today])
            ->groupBy('groups.district_id')
            ->get()
            ->keyBy('district_id');

        $names = DB::table('districts')->pluck('name', 'id');

        $districts = [];
        foreach ($list->keys()->merge($field->keys())->unique() as $districtId) {
            $l = $list->get($districtId);
            $f = $field->get($districtId);
            $lines = (int) ($l->list_lines ?? 0);
            $found = (int) ($l->list_found ?? 0);

            $districts[] = [
                'district_id' => $districtId,
                'district' => $districtId === null ? 'No district' : ($names[$districtId] ?? 'Unknown'),
                'list_lines' => $lines,
                'list_found' => $found,
                'coverage' => $lines === 0 ? 0 : (int) round($found / $lines * 100),
                'verified' => (int) ($f->verified ?? 0),
                'on_list' => (int) ($f->on_list ?? 0),
                'to_check' => (int) ($f->to_check ?? 0),
                'not_on_list' => (int) ($f->not_on_list ?? 0),
                'fingers_complete' => (int) ($f->fingers_complete ?? 0),
                'fingers_none' => (int) ($f->fingers_none ?? 0),
                'no_photo' => (int) ($f->no_photo ?? 0),
                'today' => (int) ($f->today ?? 0),
            ];
        }

        // The most work first: where the list is largest.
        usort($districts, fn (array $a, array $b): int => [$b['list_lines'], $b['verified']] <=> [$a['list_lines'], $a['verified']]);

        $totals = [];
        foreach (['list_lines', 'list_found', 'verified', 'on_list', 'to_check', 'not_on_list', 'fingers_complete', 'fingers_none', 'no_photo', 'today'] as $key) {
            $totals[$key] = array_sum(array_column($districts, $key));
        }
        $totals['coverage'] = $totals['list_lines'] === 0 ? 0 : (int) round($totals['list_found'] / $totals['list_lines'] * 100);

        return [
            'districts' => $districts,
            'totals' => $totals,
            'daily' => $this->daily($days),
            'fingers_required' => $required,
        ];
    }

    /**
     * People verified per day, for the last `$days` days, gaps filled with 0.
     *
     * @return list<array{date: string, count: int}>
     */
    private function daily(int $days): array
    {
        $from = Carbon::now()->startOfDay()->subDays($days - 1);

        $counts = Tenancy::table('farmers')
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS n')
            ->groupBy('day')
            ->pluck('n', 'day');

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i)->toDateString();
            $out[] = ['date' => $day, 'count' => (int) ($counts[$day] ?? 0)];
        }

        return $out;
    }
}
