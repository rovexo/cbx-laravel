<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use Symfony\Component\HttpFoundation\Response;

/**
 * The answer to a request whose output CBX has sent itself: the acknowledgement of a payment provider's message,
 * an invoice it printed, a download that streams. PHP has it already, status and headers included.
 *
 * Laravel still gets a response to send, so that what follows a response runs (the session is saved, the
 * application terminates: CBX sends the mails of a paid order there). An ordinary response names the status once
 * more when it is sent, which PHP refuses after the first byte ("headers already sent") and Laravel makes an
 * exception of: the provider had its answer, and nothing after it ran. This one sends nothing that is out.
 */
class SentResponse extends Response
{
    public function sendHeaders(?int $statusCode = null): static
    {
        // Nothing is out yet where the task wrote no byte: then the status and the headers are sent as ever
        return $this->isOut() ? $this : parent::sendHeaders($statusCode);
    }

    public function sendContent(): static
    {
        return $this;
    }

    /**
     * Whether PHP has begun to send the answer.
     */
    protected function isOut(): bool
    {
        return \headers_sent();
    }
}
