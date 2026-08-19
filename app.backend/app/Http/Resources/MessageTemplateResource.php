<?php

namespace App\Http\Resources;

use App\Services\Sms\MessageTemplateService;
use App\Support\Sms\SmsTriggerCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $catalog = app(SmsTriggerCatalog::class);
        $service = app(MessageTemplateService::class);
        $trigger = $catalog->get($this->code);

        $preview = $service->render($this->body, $catalog->samplesFor($this->code));

        return [
            'id' => $this->id,
            'code' => $this->code,
            'language' => $this->language->value,
            'language_label' => $this->language->label(),
            'body' => $this->body,
            'subject' => $this->subject,
            'is_active' => $this->is_active,
            'channels' => array_map(
                static fn ($channel): string => $channel->value,
                $catalog->channelsFor($this->code),
            ),

            // Catalog metadata travels with the row so the builder can render
            // the variable palette and the trigger's purpose without a second
            // request per template.
            'label' => $trigger['label'] ?? $this->code,
            'description' => $trigger['description'] ?? null,
            'default_body' => $trigger['default_body'] ?? null,
            'default_subject' => $trigger['default_subject'] ?? null,
            'is_default' => ($trigger['default_body'] ?? null) === $this->body,
            'in_catalog' => $catalog->has($this->code),
            'variables' => collect($catalog->variablesFor($this->code))
                ->map(fn (array $spec, string $name): array => [
                    'name' => $name,
                    'placeholder' => '{'.$name.'}',
                    'description' => $spec['description'],
                    'sample' => $spec['sample'],
                ])
                ->values()
                ->all(),

            // Rendered with samples, and priced — an author editing a template
            // should see the cost of their wording before they save it.
            'preview' => $preview,
            ...$service->segmentation($preview),

            'updated_at' => $this->updated_at,
            'updated_by' => $this->whenLoaded('updatedBy', fn () => $this->updatedBy ? [
                'id' => $this->updatedBy->id,
                'name' => $this->updatedBy->name,
            ] : null),
        ];
    }
}
