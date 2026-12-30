<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Mail;

/**
 * One mail of CBX as it leaves: written by CBX in the customer's language, subject and body complete. It is what
 * the queue keeps when mails wait for a worker (`mail.queue` in config/cbx.php), so it holds texts and file
 * names only.
 *
 * @phpstan-consistent-constructor A class of a site's own that extends it keeps the constructor's arguments
 */
class OutgoingMail
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     * @param list<array{path: string, name: string}> $attachments Files, each with the name the recipient sees
     */
    public function __construct(
        public readonly array $to,
        public readonly string $subject,
        public readonly string $body,
        public readonly bool $isHtml = false,
        public readonly string $from = '',
        public readonly string $fromName = '',
        public readonly array $cc = [],
        public readonly array $bcc = [],
        public readonly array $attachments = [],
    ) {
    }

    /**
     * @param list<array{path: string, name: string}> $attachments
     */
    public function withAttachments(array $attachments): static
    {
        return new static($this->to, $this->subject, $this->body, $this->isHtml, $this->from, $this->fromName, $this->cc, $this->bcc, $attachments);
    }
}
