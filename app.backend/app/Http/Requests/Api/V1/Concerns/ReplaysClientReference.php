<?php

namespace App\Http\Requests\Api\V1\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Makes a create endpoint safe to retry.
 *
 * The field apps capture records offline and push the backlog when a signal
 * appears, retrying anything they did not get an answer for. A retry of a
 * request that actually landed must return the original row, not create a
 * second one — so the client stamps each record with a `client_reference` it
 * generates itself (a UUID) and we treat a reference we already hold as a
 * replay.
 *
 * Two things have to happen for that to work, and the second is the one that
 * is easy to miss: the *validation* has to stand down too. On a replay the
 * unique national_id, the "this group is full" check and the "one chairperson
 * per group" check are all looking at the row the first attempt created, so
 * left alone they would 422 a client that is behaving correctly.
 */
trait ReplaysClientReference
{
    private bool $replayResolved = false;

    private ?Model $replayRow = null;

    /**
     * The model this request creates.
     *
     * @return class-string<Model>
     */
    abstract protected function replayModel(): string;

    /**
     * Bounded, and limited to characters a UUID or a `<device>:<n>` counter can
     * contain — the value lands in an indexed column and in audit lines.
     *
     * @return array<int, string>
     */
    protected function clientReferenceRule(): array
    {
        return ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9:._-]+$/'];
    }

    public function clientReference(): ?string
    {
        $value = trim((string) $this->input('client_reference', ''));

        return $value === '' ? null : $value;
    }

    /**
     * The row a previous attempt already created, or null if this is genuinely
     * new. Resolved once — `rules()` and the controller both ask.
     */
    public function replay(): ?Model
    {
        if ($this->replayResolved) {
            return $this->replayRow;
        }

        $this->replayResolved = true;
        $reference = $this->clientReference();

        $this->replayRow = $reference === null
            ? null
            : ($this->replayModel())::query()->where('client_reference', $reference)->first();

        return $this->replayRow;
    }

    /**
     * Convenience for the uniqueness rules, which need the key to exempt.
     */
    protected function replayKey(): ?string
    {
        return $this->replay()?->getKey();
    }
}
