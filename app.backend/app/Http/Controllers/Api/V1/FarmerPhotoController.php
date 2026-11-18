<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreFarmerPhotoRequest;
use App\Models\Farmer;
use App\Models\RecapturePermit;
use App\Services\FarmerPhotoService;
use App\Services\RecaptureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * A beneficiary's photograph.
 *
 * The picture backs up the fingerprint. It is not matched against anything —
 * PMU asked for a photograph, not for face recognition, and there is no
 * endpoint here that compares two faces. What the photograph does is let a
 * human being settle the case the matcher cannot.
 *
 * Reading one is a separate permission from reading the beneficiary's record.
 * A name, a village and a phone number are programme data; a photograph of a
 * named person is a different kind of thing, and somebody who needs the first
 * does not automatically need the second.
 */
class FarmerPhotoController extends Controller
{
    public function __construct(
        private readonly FarmerPhotoService $photos,
        private readonly RecaptureService $recapture,
    ) {}

    /**
     * Store the photograph, replacing any already on file.
     */
    public function store(StoreFarmerPhotoRequest $request, Farmer $farmer): JsonResponse
    {
        $permit = $request->filled('recapture_permit_id')
            ? $this->recapture->permitFor($farmer, $request->input('recapture_permit_id'), RecapturePermit::PHOTO)
            : null;
        $before = [
            'bytes' => $farmer->photo_bytes,
            'sha256' => $farmer->photo_sha256,
            'captured_at' => $farmer->photo_captured_at?->toIso8601String(),
        ];

        $saved = $this->photos->store(
            $farmer,
            $request->file('photo'),
            ['captured_at' => $request->date('captured_at')],
            $request->user(),
        );

        if ($permit !== null) {
            $this->recapture->photoReplaced($saved, $permit, $before, $request->user(), 'HANDSET', $request->userAgent());
        }

        return response()->json([
            'data' => [
                'has_photo' => true,
                'captured_at' => $saved->photo_captured_at?->toIso8601String(),
                'bytes' => $saved->photo_bytes,
                'sha256' => $saved->photo_sha256,
            ],
        ], 201);
    }

    /**
     * The image itself.
     *
     * Served through here rather than from a public directory, so that every
     * read passes a permission check and lands in the access log. A portrait
     * sitting behind a guessable URL is a portrait anybody can take.
     */
    public function show(Farmer $farmer): Response
    {
        // `?size=thumb` is the list's avatar: the same grant, a fraction of
        // the bytes.
        $bytes = request()->query('size') === 'thumb'
            ? $this->photos->thumbnail($farmer)
            : $this->photos->read($farmer);

        if ($bytes === null) {
            // 404 covers both "never captured" and "the row points at a file
            // that has gone". The second is a fault worth chasing, and it is
            // still not something to throw at somebody who only asked to see
            // a photograph.
            abort(404, 'There is no photograph on file for this beneficiary.');
        }

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($bytes),
            // Private, and never by a shared cache. A proxy holding
            // beneficiaries' faces is a copy nobody is managing.
            'Cache-Control' => 'private, max-age=0, no-store',
            'Content-Disposition' => 'inline; filename="beneficiary.jpg"',
        ]);
    }

    /**
     * Forget it. For a photograph taken of the wrong person — which is worse
     * than none, because somebody will trust it.
     */
    public function destroy(Farmer $farmer): JsonResponse
    {
        $removed = $this->photos->forget($farmer, request()->user());

        if (! $removed) {
            abort(404, 'There is no photograph on file for this beneficiary.');
        }

        return response()->json(['data' => ['removed' => true, 'has_photo' => false]]);
    }
}
