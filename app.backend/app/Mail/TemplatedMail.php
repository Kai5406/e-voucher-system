<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Email;

/**
 * Carries a message rendered from the template builder onto the email channel.
 *
 * Generic on purpose: the wording and subject come from `message_templates`, so
 * an email is editable in the builder exactly like an SMS. A per-trigger
 * mailable class would put half the wording back in code, where nobody without
 * a deploy can change it.
 *
 * Not itself queued — the outbox already owns queueing, retries, and status.
 * Queueing this too would create a second, invisible queue behind the first.
 */
class TemplatedMail extends Mailable
{
    use SerializesModels;

    /**
     * @param  array<string, string>  $variables  The values the body was rendered
     *                                            from. Passed through so the
     *                                            layout can lift a one-time code
     *                                            out into a panel — the thing a
     *                                            recipient is actually trying to
     *                                            copy — without the wording
     *                                            having to know it is an email.
     */
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly ?string $templateCode = null,
        public readonly array $variables = [],
    ) {
        $this->withSymfonyMessage($this->embedBrandMark(...));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.templated',
            with: [
                'body' => $this->body,
                'templateCode' => $this->templateCode,
                'variables' => $this->variables,
            ],
        );
    }

    /**
     * Inline the programme mark as a CID part.
     *
     * Done here rather than with `$message->embed()` in the Blade because the
     * header is an anonymous component and `$message` does not reach component
     * scope — the embed silently never happened. Attaching once at the message
     * level is also the only way to be sure the file is not embedded twice,
     * since markdown mail renders the same view for both the HTML and the text
     * part.
     *
     * Why inline at all: most corporate inboxes block remote images, and the
     * API host is frequently not reachable from a recipient's network anyway.
     * The header still degrades to a typographic wordmark if this is missing.
     */
    private function embedBrandMark(Email $message): void
    {
        $path = public_path((string) config('mail.brand.logo_path'));

        if (is_file($path)) {
            $message->embedFromPath($path, (string) config('mail.brand.logo_cid'), 'image/png');
        }
    }
}
