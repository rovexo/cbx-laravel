<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Illuminate\Support\Facades\Log;
use Rovexo\CbxCore\Framework\Platform\Mailer;
use Rovexo\CbxLaravel\Mail\MailQueue;
use Rovexo\CbxLaravel\Mail\MailSender;
use Rovexo\CbxLaravel\Mail\OutgoingMail;
use Throwable;

/**
 * CBX's mails go out through Laravel's mailer: the application's mail settings (MAIL_MAILER and the rest), its
 * sender (`mail.from`) and whatever it does to every mail (a global "to" on a test site, events, a log).
 *
 * A mailer of its own for CBX: name it in `mail.mailer` of config/cbx.php (one of `mail.mailers`).
 * With `mail.queue` the mails wait in the application's queue and a worker sends them (Mail\MailQueue).
 * CBX writes the whole mail itself, subject and body in the customer's language: no view of Laravel is used.
 */
class LaravelMailer implements Mailer
{
    public function getMailerFromName(): string
    {
        $name = config('mail.from.name');

        return \is_string($name) ? $name : '';
    }

    public function getMailerFromEmail(): string
    {
        $address = config('mail.from.address');

        return \is_string($address) ? $address : '';
    }

    public function sendEmail(
        string $from,
        string $fromName,
        string|array $recipient,
        string $subject,
        string $body,
        bool $isHtml = false,
        string|array|null $cc = null,
        string|array|null $bcc = null,
        string|array|null $attachmentPath = null,
    ): bool {
        $to = $this->toList($recipient);

        if ($to === []) {
            return false;
        }

        $mail = new OutgoingMail($to, $subject, $body, $isHtml, $from, $fromName, $this->toList($cc), $this->toList($bcc), $this->toFiles($attachmentPath));

        try {
            $queue = app(MailQueue::class);

            if ($queue->isOn()) {
                // Taken, not sent: a worker sends it, and what fails then is among Laravel's failed jobs
                $queue->push($mail);
            } else {
                app(MailSender::class)->send($mail);
            }
        } catch (Throwable $problem) {
            // CBX goes on (an order is not lost for a mail) and says that the mail was not taken
            Log::error('CBX could not send a mail: ' . $problem->getMessage(), ['subject' => $subject]);

            return false;
        }

        return true;
    }

    /**
     * @param string|array<array-key, mixed>|null $paths
     * @return list<array{path: string, name: string}>
     */
    protected function toFiles(string|array|null $paths): array
    {
        $files = [];

        foreach ($this->toList($paths) as $path) {
            $files[] = ['path' => $path, 'name' => \basename($path)];
        }

        return $files;
    }

    /**
     * @param string|array<array-key, mixed>|null $values
     * @return list<string>
     */
    protected function toList(string|array|null $values): array
    {
        $list = [];

        foreach ((array) $values as $value) {
            if (\is_string($value) && \trim($value) !== '') {
                $list[] = \trim($value);
            }
        }

        return $list;
    }
}
