<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Rovexo\CbxLaravel\Support\Value;
use Throwable;

/**
 * A mail of CBX that waited in the queue, sent by a worker.
 *
 * It is tried `mail.tries` times, `mail.backoff` seconds apart (config/cbx.php). A mail that failed every time is
 * among Laravel's failed jobs (`php artisan queue:failed`, `queue:retry`) and named in the application's log; its
 * files stay in the queue's folder for a retry.
 *
 * The waiting mail is encrypted with the application's key (ShouldBeEncrypted): a mail holds sign-in codes, order
 * details and addresses, and the queue's store (a table, Redis) and the failed jobs are read by more people and
 * programs than the mail itself. A job of a site's own that extends this class is encrypted as well.
 */
class SendCbxMail implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public OutgoingMail $mail)
    {
    }

    public function handle(MailSender $sender, MailQueue $queue): void
    {
        $sender->send($this->mail);
        $queue->forgetFiles($this->mail);
    }

    public function tries(): int
    {
        return \max(1, Value::int(config('cbx.mail.tries', 3)));
    }

    public function backoff(): int
    {
        return \max(0, Value::int(config('cbx.mail.backoff', 60)));
    }

    public function failed(?Throwable $problem): void
    {
        Log::error('CBX could not send a mail: ' . ($problem?->getMessage() ?? 'no reason given'), ['subject' => $this->mail->subject]);
    }
}
