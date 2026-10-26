<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TwoFactorChannel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Answer a challenge already in flight a different way.
 *
 * Unauthenticated by necessity, like the rest of the challenge endpoints:
 * the whole point is that the caller is halfway through signing in. The
 * challenge id is the bearer of that half-finished state, and whether this
 * user may actually use the requested channel is decided on the server.
 */
class SwitchChallengeChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'challenge_id' => ['required', 'uuid'],
            'channel' => ['required', Rule::enum(TwoFactorChannel::class)],
        ];
    }
}
