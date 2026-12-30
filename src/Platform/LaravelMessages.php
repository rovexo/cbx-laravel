<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Rovexo\CbxCore\Framework\Http\HtmlFilter;
use Rovexo\CbxCore\Framework\Platform\Messages;

/**
 * Messages for the person at the screen, kept in Laravel's session until a page shows them: the page being built,
 * or the next one when a redirect or an answer without a page follows. A page takes them once.
 *
 * Without a session of Laravel (the console, a route outside the group `web`) they live as long as the request.
 */
class LaravelMessages implements Messages
{
    public const SESSION_KEY = 'cbx.messages';

    /** @var list<array{text: string, type: string}> */
    protected array $ofThisRequest = [];

    public function __construct(protected HtmlFilter $filter)
    {
    }

    public function sendSystemMessage(string $text, string $type = ''): void
    {
        $text = \trim($this->filter->filter($text));

        if ($text === '') {
            return;
        }

        $message = ['text' => $text, 'type' => $this->getKnownType($type)];

        if ($this->hasSession()) {
            session()->push(self::SESSION_KEY, $message);
        } else {
            $this->ofThisRequest[] = $message;
        }
    }

    /**
     * The messages that wait, for the page that shows them. They are gone afterwards.
     *
     * @return list<array{text: string, type: string}> `text` is filtered HTML, `type` message, notice, warning or error
     */
    public function take(): array
    {
        $messages = $this->ofThisRequest;
        $this->ofThisRequest = [];

        if ($this->hasSession()) {
            $kept = session()->pull(self::SESSION_KEY, []);

            foreach (\is_array($kept) ? $kept : [] as $message) {
                if (\is_array($message) && \is_string($message['text'] ?? null) && \is_string($message['type'] ?? null)) {
                    $messages[] = ['text' => $message['text'], 'type' => $message['type']];
                }
            }
        }

        return $messages;
    }

    protected function getKnownType(string $type): string
    {
        return \in_array($type, ['notice', 'warning', 'error'], true) ? $type : 'message';
    }

    protected function hasSession(): bool
    {
        return app()->bound('request') && request()->hasSession();
    }
}
