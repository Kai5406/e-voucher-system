<?php

namespace App\Services;

use App\Enums\RosterMatchMethod;
use App\Enums\RosterMatchState;
use App\Models\Farmer;
use App\Models\RosterEntry;
use App\Models\User;
use App\Support\Roster\RosterNormaliser;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Marries an enrolled farmer to a line of PMU's beneficiary list.
 *
 * The problem this solves: PMU's list and the person standing in front of the
 * enumerator are the same human, recorded twice, badly the first time. The
 * national IDs on the list were typed from memory and are wrong often enough
 * that they cannot be the key — 4.7% of the first file is not even the right
 * shape, 65 IDs are shared by two people, and 430 are blank.
 *
 * So matching is a shortlist, not a lookup. The service ranks candidates and
 * the enumerator decides. Three rules hold it together:
 *
 *  1. **The shortlist is confined to the FO.** An enumerator registers inside
 *     one farmer organisation, and the roster says which FO each beneficiary
 *     belongs to. That turns 22,999 rows into a few hundred, and it turns
 *     1,166 repeated names across the programme into 165 repeats inside an
 *     FO — small enough for a human to resolve by asking.
 *
 *  2. **Nothing binds itself.** `suggest()` only ranks. `bind()` is always a
 *     deliberate act with an actor attached, and a manual bind must carry a
 *     note. If the roster is later shown to be wrong about somebody, the
 *     audit trail says who decided and why.
 *
 *  3. **Unmatched is a valid ending.** A beneficiary nobody can place stays
 *     UNMATCHED and the farmer stays enrolled. The two facts are independent:
 *     enrolment captures a real person with a real fingerprint whether or not
 *     PMU's spreadsheet can be reconciled with them.
 */
class RosterMatchService
{
    /** Candidates returned to the app. Long enough to hold the real one. */
    public const SHORTLIST = 10;

    /* Scores. Relative order is what matters, not the numbers. */
    private const SCORE_NATIONAL_ID = 100;

    private const SCORE_NAME_EXACT = 60;

    private const SCORE_NAME_ALL_WORDS = 45;

    private const SCORE_SURNAME_AND_FIRST = 30;

    private const SCORE_SURNAME = 12;

    private const SCORE_GENDER_AGREES = 5;

    private const SCORE_GENDER_DISAGREES = -15;

    /**
     * Rank the roster rows that might be this person.
     *
     * @param  string|null  $foCode  the FO the enumerator is working in; null
     *                               widens the search to the whole roster,
     *                               which is for the console, not the field
     * @return Collection<int, array{entry: RosterEntry, score: int, reasons: list<string>}>
     */
    public function suggest(?string $name, ?string $nationalId, ?string $foCode = null, ?string $gender = null): Collection
    {
        $name = RosterNormaliser::name($name);
        $nationalId = RosterNormaliser::nationalId($nationalId);
        $gender = RosterNormaliser::gender($gender);

        if ($name === null && $nationalId === null) {
            return collect();
        }

        return $this->candidates($name, $nationalId, $foCode)
            ->map(fn (RosterEntry $entry) => $this->score($entry, $name, $nationalId, $gender))
            ->filter(fn (array $scored) => $scored['score'] > 0)
            ->sortByDesc('score')
            ->take(self::SHORTLIST)
            ->values();
    }

    /**
     * Pull the rows worth scoring.
     *
     * Deliberately generous: an exact ID match anywhere, plus every unmatched
     * row in the FO. Scoring the whole FO in PHP is cheap (the largest FO in
     * PMU's first file has 1,708 rows) and it means a name that was typed
     * unrecognisably still appears on the list for a human to spot, which a
     * SQL LIKE would hide.
     *
     * @return Collection<int, RosterEntry>
     */
    private function candidates(?string $name, ?string $nationalId, ?string $foCode): Collection
    {
        $query = RosterEntry::query()->unmatched();

        if ($foCode !== null) {
            $query->forFo($foCode);
        } elseif ($nationalId !== null) {
            // No FO to narrow by: only an ID or a name hit is worth loading.
            $query->where(function ($q) use ($nationalId, $name) {
                $q->where('search_national_id', $nationalId);

                if ($name !== null) {
                    $q->orWhere('search_name', $name);
                }
            });
        } else {
            $query->where('search_name', $name);
        }

        $rows = $query->limit(5000)->get();

        // An ID can match a row in a different FO — somebody moved, or the FO
        // on the list is wrong. Worth showing, so fetch it too.
        if ($nationalId !== null && $foCode !== null) {
            $elsewhere = RosterEntry::query()->unmatched()
                ->where('search_national_id', $nationalId);

            // Only exclude rows we already have. This used to pass the literal
            // string 'none' as a stand-in when there was nothing to exclude,
            // and Postgres refused to cast it to a uuid — so the whole lookup
            // failed with a SQL error the moment an officer registered into an
            // FO with no unmatched roster rows left, which is the normal state
            // of a finished FO. Nothing to exclude means no clause, not a
            // fake key.
            $seen = $rows->modelKeys();
            if ($seen !== []) {
                $elsewhere->whereKeyNot($seen);
            }

            $rows = $rows->concat(
                $elsewhere->limit(self::SHORTLIST)->get()
            );
        }

        return $rows;
    }

    /**
     * Why this row might be this person, and how strongly.
     *
     * @return array{entry: RosterEntry, score: int, reasons: list<string>}
     */
    private function score(RosterEntry $entry, ?string $name, ?string $nationalId, ?string $gender): array
    {
        $score = 0;
        $reasons = [];

        if ($nationalId !== null && $entry->search_national_id === $nationalId) {
            $score += self::SCORE_NATIONAL_ID;
            $reasons[] = 'National ID matches exactly';
        }

        if ($name !== null && $entry->search_name !== null) {
            $score += $this->scoreName($name, $entry->search_name, $reasons);
        }

        if ($gender !== null && $entry->gender !== null) {
            if ($gender === $entry->gender) {
                $score += self::SCORE_GENDER_AGREES;
            } else {
                // Not disqualifying: the list's gender column has 41 junk
                // values and plenty of plain mistakes. It lowers the rank.
                $score += self::SCORE_GENDER_DISAGREES;
                $reasons[] = 'Gender on the list disagrees';
            }
        }

        return ['entry' => $entry, 'score' => $score, 'reasons' => $reasons];
    }

    /**
     * Name agreement, word by word rather than as one string, because the
     * list writes "Samuel Vincent Tembo" where the card says "Samuel Tembo"
     * and reverses given and family names about as often as not.
     *
     * @param  list<string>  $reasons
     */
    private function scoreName(string $name, string $candidate, array &$reasons): int
    {
        if ($name === $candidate) {
            $reasons[] = 'Name matches exactly';

            return self::SCORE_NAME_EXACT;
        }

        $words = array_filter(explode(' ', $name));
        $theirs = array_filter(explode(' ', $candidate));

        $shared = array_intersect($words, $theirs);

        // Every word of the shorter name appears in the longer one: a middle
        // name present on one side and not the other.
        if (count($shared) === min(count($words), count($theirs)) && $shared !== []) {
            $reasons[] = 'Every name part matches, one has an extra name';

            return self::SCORE_NAME_ALL_WORDS;
        }

        $surname = end($words);
        $theirSurname = end($theirs);
        $surnameAgrees = $surname !== false && $surname === $theirSurname;

        if ($surnameAgrees && count($shared) >= 2) {
            $reasons[] = 'Surname and a given name match';

            return self::SCORE_SURNAME_AND_FIRST;
        }

        if ($surnameAgrees) {
            $reasons[] = 'Surname matches';

            return self::SCORE_SURNAME;
        }

        if ($shared !== []) {
            $reasons[] = 'One name part matches';

            return self::SCORE_SURNAME;
        }

        return 0;
    }

    /**
     * Bind a farmer to a roster row.
     *
     * Refuses rather than overwrites in every ambiguous case: a row already
     * claimed, a farmer already holding another row, a manual bind with no
     * note. Each of those is somebody about to be double-counted, and the DB
     * unique index on `farmer_id` is the backstop for the ones that race.
     */
    public function bind(
        RosterEntry $entry,
        Farmer $farmer,
        RosterMatchMethod $method,
        ?User $actor = null,
        ?string $note = null,
    ): RosterEntry {
        if ($entry->farmer_id !== null && $entry->farmer_id !== $farmer->getKey()) {
            throw ValidationException::withMessages([
                'roster_entry_id' => 'That roster line is already bound to '
                    .($entry->farmer?->full_name ?? 'another beneficiary').'. Remove the existing match first.',
            ]);
        }

        $held = RosterEntry::query()
            ->where('farmer_id', $farmer->getKey())
            ->whereKeyNot($entry->getKey())
            ->first();

        if ($held !== null) {
            throw ValidationException::withMessages([
                'farmer_id' => $farmer->full_name.' is already bound to roster line '
                    .$held->label().'. One beneficiary, one line.',
            ]);
        }

        if ($method->needsNote() && trim((string) $note) === '') {
            throw ValidationException::withMessages([
                'match_note' => 'A justification is required for a manual match. State why this record refers to the same person.',
            ]);
        }

        $entry->forceFill([
            'farmer_id' => $farmer->getKey(),
            'match_state' => RosterMatchState::MATCHED,
            'match_method' => $method,
            'match_note' => $note,
            'matched_at' => now(),
            'matched_by_id' => $actor?->getKey(),
        ])->save();

        Auditor::log('roster.matched', $entry, [
            'farmer_id' => $farmer->getKey(),
            'farmer_name' => $farmer->full_name,
            'serial' => $entry->source_serial,
            'roster_name' => $entry->source_name,
            'roster_national_id' => $entry->source_national_id,
            'farmer_national_id' => $farmer->national_id,
            'method' => $method->value,
            'note' => $note,
        ], $actor);

        return $entry->refresh();
    }

    /**
     * Undo a binding. The farmer is untouched — they are still enrolled, with
     * their fingerprint; only the claim on PMU's line is released.
     */
    public function unbind(RosterEntry $entry, ?User $actor = null, ?string $reason = null): RosterEntry
    {
        $previous = $entry->farmer_id;

        $entry->forceFill([
            'farmer_id' => null,
            'match_state' => RosterMatchState::UNMATCHED,
            'match_method' => null,
            'match_note' => $reason,
            'matched_at' => null,
            'matched_by_id' => $actor?->getKey(),
        ])->save();

        Auditor::log('roster.unmatched', $entry, [
            'previous_farmer_id' => $previous,
            'serial' => $entry->source_serial,
            'reason' => $reason,
        ], $actor);

        return $entry->refresh();
    }

    /**
     * Take a line out of the "still to find" pile without binding anybody to
     * it: a duplicate of another line, somebody who moved away or died.
     * Always needs a reason, because this is the one action that makes a
     * listed beneficiary disappear from the worklist.
     */
    public function discard(RosterEntry $entry, string $reason, ?User $actor = null): RosterEntry
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'match_note' => 'A reason is required to exclude this record.',
            ]);
        }

        if ($entry->farmer_id !== null) {
            throw ValidationException::withMessages([
                'roster_entry_id' => 'This record is matched to a beneficiary. Remove the match before excluding it.',
            ]);
        }

        $entry->forceFill([
            'match_state' => RosterMatchState::DISCARDED,
            'match_note' => $reason,
            'matched_at' => now(),
            'matched_by_id' => $actor?->getKey(),
        ])->save();

        Auditor::log('roster.discarded', $entry, [
            'serial' => $entry->source_serial,
            'roster_name' => $entry->source_name,
            'reason' => $reason,
        ], $actor);

        return $entry->refresh();
    }

    /**
     * Progress, for the console and for PMU: how much of their list has been
     * found, per FO.
     *
     * @return array<string, mixed>
     */
    public function progress(?string $foCode = null): array
    {
        $query = RosterEntry::query();

        if ($foCode !== null) {
            $query->forFo($foCode);
        }

        $total = $query->clone()->count();
        $matched = $query->clone()->where('match_state', RosterMatchState::MATCHED)->count();
        $discarded = $query->clone()->where('match_state', RosterMatchState::DISCARDED)->count();

        return [
            'total' => $total,
            'matched' => $matched,
            'discarded' => $discarded,
            'unmatched' => $total - $matched - $discarded,
            // Rows whose own data makes them hard to find, so a supervisor
            // knows how much of the remainder is genuinely difficult.
            'no_usable_national_id' => $query->clone()
                ->where('match_state', RosterMatchState::UNMATCHED)
                ->whereNull('search_national_id')
                ->count(),
        ];
    }
}
