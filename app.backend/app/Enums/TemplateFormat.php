<?php

namespace App\Enums;

/**
 * What kind of fingerprint template the bytes are.
 *
 * Stored per row and never assumed, because a template is only meaningful to a
 * matcher that understands its format. The programme is enrolling on SecuGen
 * Hamster Plus units today, but a replacement batch years from now may be
 * another make, and a column full of bytes with no stated format is a dataset
 * nobody can ever verify against again.
 *
 * ISO is the format to prefer: it is the one that still means something if the
 * vendor changes. SG400 is SecuGen's own and only their matcher reads it.
 */
enum TemplateFormat: string
{
    /** ISO/IEC 19794-2 minutiae record. Vendor-neutral. */
    case ISO_19794_2 = 'ISO_19794_2';

    /** ANSI/INCITS 378 minutiae record. Also vendor-neutral. */
    case ANSI_378 = 'ANSI_378';

    /** SecuGen's proprietary template. Only their SDK can match it. */
    case SG400 = 'SG400';

    public function label(): string
    {
        return match ($this) {
            self::ISO_19794_2 => 'ISO 19794-2',
            self::ANSI_378 => 'ANSI 378',
            self::SG400 => 'SecuGen SG400',
        };
    }

    /**
     * Whether any conforming matcher can read this, or only one vendor's.
     *
     * Worth knowing before a procurement decision: an enrolment stored only in
     * a proprietary format locks the programme to one supplier for the life of
     * the data.
     */
    public function isVendorNeutral(): bool
    {
        return $this !== self::SG400;
    }

    public static function preferred(): self
    {
        return self::ISO_19794_2;
    }
}
