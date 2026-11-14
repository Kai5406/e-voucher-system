<?php

namespace App\Services;

use App\Models\Farmer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The beneficiary's photograph.
 *
 * A face backs up a finger. It is not a second biometric and nothing compares
 * it to anything — PMU asked for a picture, not for face recognition, and this
 * class is deliberately incapable of the second. What it gives a human being
 * is the ability to settle a case the matcher cannot: a worn fingertip, a
 * disputed hand-over, an audit months later with nobody left who was there.
 *
 * Three rules, and they are the whole class:
 *
 *  1. **The bytes never go in the database.** `farmers` carries a path, a
 *     size and a hash. A face embedded in a beneficiary row travels wherever
 *     that row travels — exports, logs, a spreadsheet on somebody's laptop.
 *  2. **The file is private.** The `local` disk is `storage/app/private`.
 *     Never the `public` disk, which is a directory anybody with the URL can
 *     read, and a photograph of a named person is not a logo.
 *  3. **One photograph per beneficiary.** Replacing deletes the old file
 *     rather than leaving it. Portraits of real people accumulating in a
 *     directory nobody lists is how a leak happens quietly.
 *
 * Business logic lives here and the controller stays thin, as everywhere else
 * in this backend.
 */
class FarmerPhotoService
{
    /**
     * The only disk this class will write to.
     *
     * Named here rather than read from `filesystems.default`, because that
     * default can be changed to `public` by somebody solving an unrelated
     * problem, and the photographs would follow it without a word.
     */
    public const DISK = 'local';

    /**
     * Where under the disk. One directory per month, so a directory listing
     * stays a thing a human can read and a retention sweep has something to
     * point at.
     */
    public const PREFIX = 'farmer-photos';

    /** The list thumbnail, the portrait's 3:4 shape at a fifth of its size. */
    public const THUMB_WIDTH = 48;

    public const THUMB_HEIGHT = 64;

    /**
     * Store a photograph, replacing any already on file.
     *
     * @param  array<string, mixed>  $meta  `captured_at` from the handset, if it sent one.
     */
    public function store(
        Farmer $farmer,
        UploadedFile $photo,
        array $meta = [],
        ?User $actor = null,
    ): Farmer {
        $previous = $farmer->photo_path;

        $path = $photo->store($this->directory(), self::DISK);

        if ($path === false) {
            // Reported rather than swallowed. A capture the officer believes
            // was taken, that silently did not land, is worse than an error:
            // nobody goes back for it.
            throw new \RuntimeException('The photograph could not be written to storage.');
        }

        $disk = Storage::disk(self::DISK);

        $farmer->photo_path = $path;
        // A handset whose clock runs fast reports a shutter in the future.
        // The server's clock is the one that is right, so it caps the time.
        $farmer->photo_captured_at = isset($meta['captured_at'])
            ? min($meta['captured_at'], now())
            : now();
        $farmer->photo_bytes = $disk->size($path);
        // Of the stored file, not of the upload. If the two differ, the stored
        // one is what anybody will later open, so it is the one worth hashing.
        $farmer->photo_sha256 = hash('sha256', (string) $disk->get($path));
        $farmer->save();

        // The old file goes only once the new row is committed. The other
        // order loses the photograph if the save fails.
        if (filled($previous) && $previous !== $path) {
            $disk->delete($previous);
        }

        Auditor::log('farmer.photo.captured', $farmer, [
            'bytes' => $farmer->photo_bytes,
            'sha256' => $farmer->photo_sha256,
            'captured_at' => $farmer->photo_captured_at?->toIso8601String(),
            'replaced' => filled($previous),
        ], $actor);

        return $farmer;
    }

    /**
     * Forget the photograph.
     *
     * The same reasoning as forgetting a fingerprint: a picture of the wrong
     * person is worse than none, because somebody will trust it.
     */
    public function forget(Farmer $farmer, ?User $actor = null): bool
    {
        if (blank($farmer->photo_path)) {
            return false;
        }

        $path = $farmer->photo_path;

        Storage::disk(self::DISK)->delete($path);

        $farmer->photo_path = null;
        $farmer->photo_captured_at = null;
        $farmer->photo_bytes = null;
        $farmer->photo_sha256 = null;
        $farmer->save();

        Auditor::log('farmer.photo.forgotten', $farmer, [], $actor);

        return true;
    }

    /**
     * The file's contents, or null when there is nothing on file.
     *
     * Null also covers the row that points at a file that is no longer there.
     * That is a fault worth knowing about, and it is still not a reason to
     * throw at somebody who only asked to see a photograph.
     */
    public function read(Farmer $farmer): ?string
    {
        if (blank($farmer->photo_path)) {
            return null;
        }

        $disk = Storage::disk(self::DISK);

        return $disk->exists($farmer->photo_path)
            ? $disk->get($farmer->photo_path)
            : null;
    }

    /**
     * A thumbnail for a list row, or null when there is no photograph.
     *
     * 48x64 at modest quality is about 2 KB, against 45 KB for the portrait,
     * so a page of 100 beneficiaries costs what two portraits cost. Made on
     * request and never stored: one more copy of a face on disk is one more
     * file that has to be found when the original is forgotten.
     */
    public function thumbnail(Farmer $farmer): ?string
    {
        $bytes = $this->read($farmer);
        $image = $bytes === null ? false : @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        $small = imagescale($image, self::THUMB_WIDTH, self::THUMB_HEIGHT, IMG_BICUBIC);

        if ($small === false) {
            return null;
        }

        ob_start();
        imagejpeg($small, null, 70);

        return (string) ob_get_clean();
    }

    /**
     * Whether the stored file still matches the hash written with it.
     *
     * For the audit case. A photograph that has been swapped or truncated
     * should be discoverable before somebody relies on it, not after.
     */
    public function intact(Farmer $farmer): ?bool
    {
        $bytes = $this->read($farmer);

        if ($bytes === null || blank($farmer->photo_sha256)) {
            return null;
        }

        return hash_equals($farmer->photo_sha256, hash('sha256', $bytes));
    }

    private function directory(): string
    {
        return self::PREFIX.'/'.now()->format('Y/m');
    }

    /**
     * A filename for a photograph being written by hand (a seeder, a test).
     *
     * Random, never derived from the beneficiary. A directory listing of
     * `MW1234AB.jpg` tells anybody who can see the filenames which national
     * IDs are on the programme, without opening a single file.
     */
    public function filename(): string
    {
        return Str::uuid()->toString().'.jpg';
    }
}
