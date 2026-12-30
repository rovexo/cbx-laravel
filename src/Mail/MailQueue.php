<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Mail;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Rovexo\CbxLaravel\Support\Value;

/**
 * Mails that wait for a worker: `mail.queue` in config/cbx.php (CBX_MAIL_QUEUE). The request that causes a mail
 * (an order, a quote, a code to sign in with) then does not wait for the mail server.
 *
 * CBX often deletes a file after the mail it was made for (an invoice written for one mail). So the files of a
 * waiting mail are copied to a folder of its own under CBX's data folder (tmp/mail-queue), which the worker
 * removes after the mail has left. The worker has to see that folder: the same disk as the web server's.
 */
class MailQueue
{
    public function __construct(protected Filesystem $files, protected Dispatcher $bus)
    {
    }

    public function isOn(): bool
    {
        return (bool) config('cbx.mail.queue', false);
    }

    /**
     * Puts the mail into the application's queue.
     *
     * @throws \Throwable What the queue says when it cannot take the mail
     */
    public function push(OutgoingMail $mail): void
    {
        $job = $this->makeJob($this->keepFiles($mail));

        $connection = config('cbx.mail.queue_connection');
        $queue = config('cbx.mail.queue_name');

        if (\is_string($connection) && $connection !== '' && \method_exists($job, 'onConnection')) {
            $job->onConnection($connection);
        }

        if (\is_string($queue) && $queue !== '' && \method_exists($job, 'onQueue')) {
            $job->onQueue($queue);
        }

        // Not the helper dispatch(): it sends when its answer is forgotten, and what fails then is nobody's to catch
        $this->bus->dispatch($job);
    }

    /**
     * Removes the files kept for a mail, after it has left.
     */
    public function forgetFiles(OutgoingMail $mail): void
    {
        $root = $this->getFolder() . '/';

        foreach ($mail->attachments as $attachment) {
            $folder = \dirname($attachment['path']);

            // Only what this class made: a folder of one mail, directly under the queue's
            if (\str_starts_with($folder, $root) && \dirname($folder) . '/' === $root) {
                $this->files->deleteDirectory($folder);
            }
        }
    }

    public function getFolder(): string
    {
        return \rtrim(Value::text(config('cbx.data_dir')), '/') . '/tmp/mail-queue';
    }

    /**
     * The job a worker runs: SendCbxMail, or the class named in `mail.job`, which gets the mail in its constructor.
     */
    protected function makeJob(OutgoingMail $mail): object
    {
        $class = config('cbx.mail.job');
        $class = (\is_string($class) && \class_exists($class)) ? $class : SendCbxMail::class;

        return new $class($mail);
    }

    protected function keepFiles(OutgoingMail $mail): OutgoingMail
    {
        $kept = [];
        $folder = '';

        foreach ($mail->attachments as $attachment) {
            if (!\is_file($attachment['path'])) {
                continue;
            }

            if ($folder === '') {
                $folder = $this->getFolder() . '/' . Str::uuid()->toString();
                $this->files->ensureDirectoryExists($folder, 0770);
            }

            // Two files of one name in one mail: each keeps its content
            $path = $folder . '/' . \count($kept) . '-' . \basename($attachment['path']);
            $this->files->copy($attachment['path'], $path);
            $kept[] = ['path' => $path, 'name' => $attachment['name']];
        }

        return $mail->withAttachments($kept);
    }
}
