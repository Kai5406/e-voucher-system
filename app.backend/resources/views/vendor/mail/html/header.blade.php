@props(['url', 'logo' => null])
{{-- `logo` is a `cid:` reference passed down by a mailable that inlined the
     mark (see TemplatedMail::withSymfonyMessage). Anything that did not gets
     the absolute URL, which works but is subject to the recipient's
     block-remote-images setting. --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
<img src="{{ $logo ?: config('mail.brand.logo_url') }}" class="logo" alt="{{ config('mail.brand.eyebrow') }}">
{{-- Typographic wordmark under the mark. This is what carries the brand when
     images are blocked, so it is not decoration — remove it and a blocked
     email arrives anonymous. --}}
<div class="brand-name">{{ config('mail.brand.name') }}</div>
<div class="brand-eyebrow">{{ config('mail.brand.eyebrow') }}</div>
</a>
</td>
</tr>
