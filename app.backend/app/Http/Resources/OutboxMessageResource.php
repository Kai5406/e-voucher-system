<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OutboxMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'template_code' => $this->template_code,
            // Which way this one travelled. The same trigger can go out by SMS
            // to a handset and by email to a console, so the channel belongs to
            // the message and the UI must be able to tell them apart.
            'channel' => $this->channel?->value,
            'channel_label' => $this->channel?->label(),
            'language' => $this->language?->value,
            'recipient' => $this->recipient,
            'variables' => $this->variables,

            'state' => $this->state->value,
            'state_label' => $this->state->label(),
            'attempts' => $this->attempts,
            'next_attempt_at' => $this->next_attempt_at,
            'error' => $this->error,

            'provider_message_id' => $this->provider_message_id,
            'sent_at' => $this->sent_at,

            'correlation_type' => $this->correlation_type,
            'correlation_id' => $this->correlation_id,

            // Drives which buttons the UI offers, so the client does not have
            // to re-implement the state machine and drift from it.
            'can_retry' => $this->state->isManuallyRetryable(),
            'can_cancel' => $this->state->isRetryable(),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
