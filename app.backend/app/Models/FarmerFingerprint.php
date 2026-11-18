<?php

namespace App\Models;

use App\Enums\FingerPosition;
use App\Enums\TemplateFormat;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored fingerprint template.
 *
 * `$hidden` carries the template itself. That is deliberate and is the most
 * important line in the class: anything that serialises a farmer — a resource,
 * a log line, an exception payload sent to an error tracker — would otherwise
 * carry beneficiaries' biometrics with it. The template is read by the one
 * endpoint that exists to serve it, and nowhere else.
 */
#[Fillable([
    'farmer_id',
    'finger',
    'template_format',
    'template',
    'quality',
    'device_model',
    'device_serial',
    'captured_at',
    'captured_by_id',
    'captured_via',
    'identity_check',
    'client_reference',
])]
class FarmerFingerprint extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * @var list<string>
     */
    protected $hidden = ['template'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'finger' => FingerPosition::class,
            'template_format' => TemplateFormat::class,
            'quality' => 'integer',
            'captured_at' => 'datetime',
        ];
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    public function capturedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by_id');
    }

    /**
     * Whether this capture is good enough to rely on at a counter.
     *
     * A weak template still enrols — refusing one would send a beneficiary
     * away over something they cannot change about their hands — but it goes
     * on the list to re-take on the next visit.
     */
    public function isStrong(): bool
    {
        return $this->quality !== null
            && $this->quality >= (int) config('biometrics.good_quality', 60);
    }

    /**
     * How big the decoded template is, for the console. Reading the size
     * without reading the template means the screen can show that something
     * is stored without the bytes leaving the server.
     */
    public function templateBytes(): int
    {
        return strlen((string) base64_decode((string) $this->template, true));
    }
}
