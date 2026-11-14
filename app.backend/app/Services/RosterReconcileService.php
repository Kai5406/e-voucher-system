<?php

namespace App\Services;

use App\Enums\RosterMatchMethod;
use App\Models\Farmer;
use App\Models\RosterEntry;
use App\Models\User;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The matching queue: people verified in the field who did not meet their
 * line on PMU's list.
 *
 * In the field the handset matches on the scanned National ID, or on the
 * name inside one FO. That misses the people PMU's file got wrong — 443 rows
 * with no ID, 375 with a malformed one — and anyone verified into the wrong
 * FO. They are real and verified, with a fingerprint, so they were saved as
 * "not on the list". This finds their line afterwards.
 *
 * Same rule as RosterMatchService: **nothing binds itself.** The queue only
 * ranks. A person at the office confirms each match with a note (method
 * OFFICE), or says the farmer is not on the list, and both are undoable and
 * audited. A wrong automatic match would pay out against the wrong line and
 * nobody would notice.
 *
 * Wider than the field search on purpose: the whole district, not one FO,
 * and near misses on both the ID and the spelling of the name.
 */
class RosterReconcileService
{
    /** Candidates shown per farmer. */
    public const SHORTLIST = 5;

    /** Below this a candidate is noise, not a lead. */
    public const FLOOR = 25;

    /*
     * Scores. Order matters, not the numbers; an exact ID still outranks
     * everything, as in the field.
     */
    private const ID_EXACT = 100;

    private const ID_LOOKALIKE = 80;

    private const ID_ONE_OFF = 60;

    private const ID_TWO_OFF = 25;

    private const NAME_EXACT = 60;

    private const NAME_ALL_WORDS = 45;

    private const NAME_SPELLING = 35;

    private const NAME_SURNAME_AND_FIRST = 30;

    private const NAME_ONE_PART = 12;

    private const SAME_FO = 15;

    private const GENDER_AGREES = 5;

    private const GENDER_DISAGREES = -15;

    /**
     * Characters typists and card readers confuse, folded onto one value.
     * A list ID that equals the card once both are folded is very probably
     * the same ID typed wrong.
     */
    private const LOOKALIKE = ['O' => '0', 'Q' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'G' => '6', 'B' => '8'];

    /** @var array<string, Collection<int, object>> district (or '') => unmatched rows */
    private array $pools = [];

    /**
     * The farmer side of the score, worked out once per request.
     *
     * @var array<string, string>
     */
    private array $cardLookalike = [];

    /** @var array<string, list<string>> */
    private array $nameWords = [];

    /**
     * Farmers still to look at: no list line, and not yet checked.
     */
    public function waiting(?string $districtId = null, ?string $search = null): Builder
    {
        return Farmer::query()
            ->whereDoesntHave('rosterEntry')
            ->whereNull('roster_checked_at')
            ->when($districtId, fn (Builder $q) => $q->whereHas('group', fn (Builder $g) => $g->where('district_id', $districtId)))
            ->when($search, function (Builder $q) use ($search) {
                // Postgres has ilike; SQLite (tests) is case-insensitive on like.
                $op = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $q->where(fn (Builder $w) => $w->where('full_name', $op, '%'.$search.'%')
                    ->orWhere('national_id', $op, '%'.$search.'%'));
            });
    }

    /**
     * One page of the queue, each farmer with their best candidates.
     *
     * @return array{page: LengthAwarePaginator, candidates: array<string, list<array{entry: RosterEntry, score: int, reasons: list<string>}>>}
     */
    public function page(?string $districtId, ?string $search, int $perPage): array
    {
        $page = $this->waiting($districtId, $search)
            ->with('group')
            ->orderBy('created_at')
            ->paginate($perPage);

        $candidates = [];
        foreach ($page->items() as $farmer) {
            $candidates[$farmer->getKey()] = $this->candidates($farmer);
        }

        return ['page' => $page, 'candidates' => $candidates];
    }

    /**
     * The list lines that might be this farmer, best first.
     *
     * @return list<array{entry: RosterEntry, score: int, reasons: list<string>}>
     */
    public function candidates(Farmer $farmer): array
    {
        $farmer->loadMissing('group');

        $name = RosterNormaliser::name($farmer->full_name);
        $nationalId = RosterNormaliser::nationalId($farmer->national_id);
        $gender = RosterNormaliser::gender($farmer->gender);
        $foCode = $farmer->group?->group_code;

        $scored = [];
        foreach ($this->pool($farmer->group?->district_id) as $row) {
            [$score, $reasons] = $this->score($row, $name, $nationalId, $gender, $foCode);
            if ($score >= self::FLOOR) {
                $scored[$row->id] = [$score, $reasons];
            }
        }

        arsort($scored);
        $scored = array_slice($scored, 0, self::SHORTLIST, true);

        $entries = RosterEntry::query()->whereKey(array_keys($scored))->get()->keyBy('id');

        $out = [];
        foreach ($scored as $id => [$score, $reasons]) {
            if ($entry = $entries->get($id)) {
                $out[] = ['entry' => $entry, 'score' => $score, 'reasons' => $reasons];
            }
        }

        return $out;
    }

    /**
     * Confirm a match from the queue.
     */
    public function confirm(RosterEntry $entry, Farmer $farmer, string $note, User $actor): RosterEntry
    {
        return app(RosterMatchService::class)->bind($entry, $farmer, RosterMatchMethod::OFFICE, $actor, $note);
    }

    /**
     * The office looked and this farmer is not on PMU's list. Takes them out
     * of the queue; the note is the reason SAPP will be asked about.
     */
    public function notOnList(Farmer $farmer, string $note, User $actor): Farmer
    {
        if (trim($note) === '') {
            throw ValidationException::withMessages([
                'note' => 'Say why this farmer is not on the list, for example "searched by name and ID in the whole district".',
            ]);
        }

        if ($farmer->rosterEntry()->exists()) {
            throw ValidationException::withMessages([
                'farmer_id' => 'This farmer is matched to a line on the list. Remove that match first.',
            ]);
        }

        $farmer->forceFill([
            'roster_checked_at' => now(),
            'roster_checked_by_id' => $actor->getKey(),
            'roster_check_note' => $note,
        ])->save();

        Auditor::log('roster.not_on_list', $farmer, ['note' => $note], $actor);

        return $farmer;
    }

    /**
     * Put a farmer back in the queue.
     */
    public function reopen(Farmer $farmer, User $actor): Farmer
    {
        $farmer->forceFill([
            'roster_checked_at' => null,
            'roster_checked_by_id' => null,
            'roster_check_note' => null,
        ])->save();

        Auditor::log('roster.check_reopened', $farmer, [], $actor);

        return $farmer;
    }

    /**
     * The unmatched lines worth scoring, loaded once per request and per
     * district. Only the columns the score reads: a district is a few
     * thousand rows, and the full models are fetched for the winners only.
     *
     * @return Collection<int, object>
     */
    private function pool(?string $districtId): Collection
    {
        // Each row is split into words and given its look-alike ID here, once,
        // rather than again for every farmer on the page it is scored against.
        return $this->pools[$districtId ?? ''] ??= RosterEntry::query()
            ->unmatched()
            ->when($districtId, fn (Builder $q) => $q->where('district_id', $districtId))
            ->toBase()
            ->get(['id', 'search_name', 'search_national_id', 'gender', 'source_fo_code'])
            ->each(function (object $row) {
                $row->words = $row->search_name === null ? [] : self::words($row->search_name);
                $row->id_lookalike = $row->search_national_id === null ? null : strtr($row->search_national_id, self::LOOKALIKE);
            });
    }

    /**
     * @return list<string>
     */
    private static function words(string $name): array
    {
        return array_values(array_filter(explode(' ', $name)));
    }

    /**
     * @return array{0: int, 1: list<string>}
     */
    private function score(object $row, ?string $name, ?string $nationalId, ?string $gender, ?string $foCode): array
    {
        $score = 0;
        $reasons = [];

        if ($nationalId !== null && $row->search_national_id !== null) {
            $score += $this->scoreId($nationalId, $row->search_national_id, $reasons, $row->id_lookalike ?? null);
        }

        if ($name !== null && $row->search_name !== null) {
            $score += $this->scoreName($name, $row->search_name, $reasons, $row->words ?? null);
        }

        // Nothing but the FO and the gender in common is not a lead.
        if ($score === 0) {
            return [0, []];
        }

        if ($foCode !== null && $row->source_fo_code === $foCode) {
            $score += self::SAME_FO;
            $reasons[] = 'Same FO';
        }

        if ($gender !== null && $row->gender !== null) {
            if ($gender === $row->gender) {
                $score += self::GENDER_AGREES;
            } else {
                $score += self::GENDER_DISAGREES;
                $reasons[] = 'Gender on the list disagrees';
            }
        }

        return [$score, $reasons];
    }

    /**
     * @param  list<string>  $reasons
     */
    private function scoreId(string $card, string $list, array &$reasons, ?string $listLookalike = null): int
    {
        if ($card === $list) {
            $reasons[] = 'National ID matches exactly';

            return self::ID_EXACT;
        }

        $this->cardLookalike[$card] ??= strtr($card, self::LOOKALIKE);
        if ($this->cardLookalike[$card] === ($listLookalike ?? strtr($list, self::LOOKALIKE))) {
            $reasons[] = 'National ID matches apart from look-alike characters (0/O, 1/I, 5/S, 8/B)';

            return self::ID_LOOKALIKE;
        }

        // Short IDs are too easy to land near by chance.
        if (min(strlen($card), strlen($list)) < 6) {
            return 0;
        }

        // PHP's own levenshtein() is C and fast. Two edits here, a swap
        // counted as one, can never be more than four of its edits, so
        // anything further off is skipped before the slow check runs.
        if (levenshtein($card, $list) > 4) {
            return 0;
        }

        $distance = self::distance($card, $list);

        if ($distance === 1) {
            $reasons[] = 'National ID differs by one character';

            return self::ID_ONE_OFF;
        }

        if ($distance === 2) {
            $reasons[] = 'National ID differs by two characters';

            return self::ID_TWO_OFF;
        }

        return 0;
    }

    /**
     * Word by word, as in the field, plus spelling: "Chikondi" on the card
     * and "Chikhondi" on the list are one name.
     *
     * @param  list<string>  $reasons
     */
    private function scoreName(string $name, string $candidate, array &$reasons, ?array $theirs = null): int
    {
        if ($name === $candidate) {
            $reasons[] = 'Name matches exactly';

            return self::NAME_EXACT;
        }

        $words = $this->nameWords[$name] ??= self::words($name);
        $theirs ??= self::words($candidate);
        if ($words === [] || $theirs === []) {
            return 0;
        }

        $exact = count(array_intersect($words, $theirs));
        $close = 0;
        foreach ($words as $word) {
            foreach ($theirs as $their) {
                // levenshtein() first, for speed: one edit, a swap counted
                // as one, is at most two of its edits.
                if ($word === $their || (strlen($word) >= 4 && abs(strlen($word) - strlen($their)) <= 1 && levenshtein($word, $their) <= 2 && self::distance($word, $their) <= 1)) {
                    $close++;
                    break;
                }
            }
        }

        $shorter = min(count($words), count($theirs));

        if ($exact === $shorter) {
            $reasons[] = 'Every name part matches, one has an extra name';

            return self::NAME_ALL_WORDS;
        }

        if ($close >= $shorter && $shorter >= 2) {
            $reasons[] = 'Name matches allowing for spelling';

            return self::NAME_SPELLING;
        }

        if (end($words) === end($theirs) && $exact >= 2) {
            $reasons[] = 'Surname and a given name match';

            return self::NAME_SURNAME_AND_FIRST;
        }

        if ($close > 0) {
            $reasons[] = 'One name part matches';

            return self::NAME_ONE_PART;
        }

        return 0;
    }

    /**
     * Edit distance counting a swap of two neighbours as one edit, because a
     * swap is the commonest typing slip ("WTNYDWC4" for "WTNYWDC4").
     */
    private static function distance(string $a, string $b): int
    {
        $la = strlen($a);
        $lb = strlen($b);
        if (abs($la - $lb) > 2) {
            return 3;
        }

        $d = [];
        for ($i = 0; $i <= $la; $i++) {
            $d[$i][0] = $i;
        }
        for ($j = 0; $j <= $lb; $j++) {
            $d[0][$j] = $j;
        }

        for ($i = 1; $i <= $la; $i++) {
            for ($j = 1; $j <= $lb; $j++) {
                $cost = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$i][$j] = min($d[$i - 1][$j] + 1, $d[$i][$j - 1] + 1, $d[$i - 1][$j - 1] + $cost);

                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $d[$la][$lb];
    }
}
