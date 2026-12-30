<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Mail;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/**
 * Hands a mail of CBX to Laravel's mailer: at once, during the request, or later by a worker of the queue
 * (SendCbxMail). The application's mail settings, its sender and whatever it does to every mail apply either way.
 */
class MailSender
{
    /**
     * @throws \Throwable What the mailer says when the mail cannot leave
     */
    public function send(OutgoingMail $mail): void
    {
        $write = function (Message $message) use ($mail): void {
            $message->to($mail->to)->subject($mail->subject);

            if ($mail->from !== '') {
                $message->from($mail->from, ($mail->fromName !== '') ? $mail->fromName : null);
            }

            if ($mail->cc !== []) {
                $message->cc($mail->cc);
            }

            if ($mail->bcc !== []) {
                $message->bcc($mail->bcc);
            }

            foreach ($mail->attachments as $attachment) {
                if (\is_file($attachment['path'])) {
                    $message->attach($attachment['path'], ['as' => $attachment['name']]);
                }
            }
        };

        $name = config('cbx.mail.mailer');
        $mailer = Mail::mailer(\is_string($name) && $name !== '' ? $name : null);

        if ($mail->isHtml) {
            $mailer->html($mail->body, $write);
        } else {
            $mailer->raw($mail->body, $write);
        }
    }
}
