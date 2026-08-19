@php
    /**
     * A one-time code is the one thing a recipient opens this mail to copy, so
     * it gets lifted out of the sentence into a panel of its own. Everything
     * else renders as the author wrote it.
     */
    $code = $variables['code'] ?? null;
    $lines = array_values(array_filter(
        array_map('trim', preg_split('/\r\n|\r|\n/', $body)),
        static fn (string $line): bool => $line !== '',
    ));

    // Points the header at the inline part this mailable attaches. Null when
    // the file is missing, which sends the header to its URL fallback rather
    // than to a broken image.
    $logo = is_file(public_path((string) config('mail.brand.logo_path')))
        ? 'cid:'.config('mail.brand.logo_cid')
        : null;
@endphp
<x-mail::message :logo="$logo">
@if ($code)
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" style="padding: 4px 0 26px;">
<div style="font-size: 10.5px; font-weight: 700; letter-spacing: 1.4px; text-transform: uppercase; color: #5d6f62; margin-bottom: 10px;">Your verification code</div>
<div style="display: inline-block; padding: 16px 28px; border-radius: 12px; background-color: #f4f9fc; border: 1px solid rgba(0, 110, 182, 0.18); font-size: 34px; font-weight: 800; letter-spacing: 10px; color: #004f88; line-height: 1;">{{ $code }}</div>
</td>
</tr>
</table>
@endif

{{-- The body comes from the template builder. Emitted as plain lines rather
     than raw markdown so an author writing wording for an SMS cannot
     accidentally produce broken HTML in the email version of the same
     message. --}}
@foreach ($lines as $line)
{{ $line }}

@endforeach

<x-slot:subcopy>
Sent automatically by the {{ config('mail.brand.name') }}. Please do not reply to this address — nobody reads replies here. If something looks wrong, contact your administrator.
</x-slot:subcopy>
</x-mail::message>
