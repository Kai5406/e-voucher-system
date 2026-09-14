<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SmsLanguage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PreviewMessageTemplateRequest;
use App\Http\Requests\Api\V1\StoreMessageTemplateRequest;
use App\Http\Requests\Api\V1\UpdateMessageTemplateRequest;
use App\Http\Resources\MessageTemplateResource;
use App\Models\MessageTemplate;
use App\Services\Auditor;
use App\Services\Sms\MessageTemplateService;
use App\Support\Sms\SmsTriggerCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The SMS template builder.
 *
 * Triggers and their variables are fixed in {@see SmsTriggerCatalog} — a
 * template author cannot invent an event that nothing fires, or reference a
 * value nothing supplies. What is editable is the wording around those
 * variables, which is what this controller exposes.
 */
class MessageTemplateController extends Controller
{
    public function __construct(
        private readonly MessageTemplateService $templates,
        private readonly SmsTriggerCatalog $catalog,
    ) {}

    /**
     * Every editable template, each carrying the catalog metadata the builder
     * needs to render its variable palette without a second round trip.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = MessageTemplate::query()->with('updatedBy');

        if ($code = $request->query('code')) {
            $query->where('code', $code);
        }
        if ($language = $request->query('language')) {
            $query->where('language', $language);
        }

        return MessageTemplateResource::collection(
            $query->orderBy('code')->orderBy('language')->get()
        );
    }

    /**
     * The catalog itself: triggers, their variables, descriptions, and samples.
     *
     * Served separately from the templates so the builder can render the
     * variable palette and the "add a translation" picker even for a trigger
     * that has no row in a given language yet.
     */
    public function catalog(): JsonResponse
    {
        $triggers = [];

        foreach ($this->catalog->all() as $code => $trigger) {
            $triggers[] = [
                'code' => $code,
                'label' => $trigger['label'],
                'description' => $trigger['description'],
                'default_body' => $trigger['default_body'],
                'default_subject' => $trigger['default_subject'] ?? null,
                'channels' => array_map(
                    static fn ($channel): string => $channel->value,
                    $this->catalog->channelsFor($code),
                ),
                'variables' => collect($trigger['variables'])
                    ->map(fn (array $spec, string $name): array => [
                        'name' => $name,
                        'placeholder' => '{'.$name.'}',
                        'description' => $spec['description'],
                        'sample' => $spec['sample'],
                    ])
                    ->values()
                    ->all(),
            ];
        }

        return response()->json([
            'data' => [
                'triggers' => $triggers,
                'languages' => collect(SmsLanguage::cases())
                    ->map(fn (SmsLanguage $l): array => ['value' => $l->value, 'label' => $l->label()])
                    ->all(),
                'placeholder_syntax' => '{variable_name}',
            ],
        ]);
    }

    /**
     * Start a translation: a new (code, language) row, prefilled with the
     * English wording and switched off until the translator is done.
     */
    public function store(StoreMessageTemplateRequest $request): JsonResponse
    {
        $template = $this->templates->createTranslation(
            $request->validated('code'),
            SmsLanguage::from($request->validated('language')),
            $request->user(),
        );

        return MessageTemplateResource::make($template->load('updatedBy'))
            ->response()
            ->setStatusCode(201);
    }

    public function show(MessageTemplate $messageTemplate): MessageTemplateResource
    {
        return MessageTemplateResource::make($messageTemplate->load('updatedBy'));
    }

    /**
     * Save new wording. Rejects placeholders the trigger does not supply.
     */
    public function update(UpdateMessageTemplateRequest $request, MessageTemplate $messageTemplate): MessageTemplateResource
    {
        $this->templates->updateBody(
            $messageTemplate,
            (string) $request->validated('body'),
            $request->user(),
            $request->has('is_active') ? $request->boolean('is_active') : null,
            $request->validated('subject'),
        );

        return MessageTemplateResource::make($messageTemplate->fresh('updatedBy'));
    }

    /**
     * Restore the wording this trigger shipped with.
     */
    public function reset(Request $request, MessageTemplate $messageTemplate): MessageTemplateResource
    {
        $this->templates->resetToDefault($messageTemplate, $request->user());

        return MessageTemplateResource::make($messageTemplate->fresh('updatedBy'));
    }

    /**
     * Render a draft body against the catalog's sample values, and price it.
     *
     * Drives the live preview: the author sees the message as a beneficiary
     * will, plus the segment count — the difference between a 160- and a
     * 161-character template is the whole SMS budget doubling.
     */
    public function preview(PreviewMessageTemplateRequest $request): JsonResponse
    {
        $code = (string) $request->validated('code');
        $body = (string) $request->validated('body');

        $rendered = $this->templates->render($body, $this->catalog->samplesFor($code));

        return response()->json([
            'data' => [
                'rendered' => $rendered,
                'unknown_variables' => $this->catalog->unknownPlaceholders($code, $body),
                'unused_variables' => $this->catalog->unusedVariables($code, $body),
                ...$this->templates->segmentation($rendered),
            ],
        ]);
    }

    /**
     * Mirror the catalog into the table — the same idea as the permissions
     * Sync button. Creates a missing English row for any new trigger and
     * reports rows whose trigger has left the catalog.
     */
    public function sync(Request $request): JsonResponse
    {
        $result = $this->templates->sync();

        Auditor::log('message_template.synced', null, $result, $request->user(), module: 'notifications');

        return response()->json(['data' => $result]);
    }
}
