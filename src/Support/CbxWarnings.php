<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Support;

use Illuminate\Support\Facades\Log;

/**
 * What becomes of a PHP warning or notice in CBX's own code. Laravel makes an exception of every one, in
 * production too; on the content management systems CBX grew up with, a warning is a line in a log and the page
 * is answered. Parts of CBX count on that: they ask PHP to read something and take "could not" for an answer
 * (a carrier account's settings that are no ini text), and PHP warns while it says so.
 *
 * So a warning or a notice raised in a file of the component or of the store's customization folder is written
 * to the application's log (level warning, with file and line) and the request goes on. Everything else is
 * Laravel's as before: errors of every other kind, and warnings in the application's and every other package's
 * code.
 *
 * `cbx.warnings` in config/cbx.php (CBX_WARNINGS): `log` (the default) or `throw` to have Laravel's own rule
 * for CBX as well, e.g. in a test run.
 */
class CbxWarnings
{
    /** The kinds this is about; deprecations are Laravel's to log already */
    protected const LEVELS = \E_WARNING | \E_NOTICE | \E_USER_WARNING | \E_USER_NOTICE;

    /** @var callable|null */
    protected $previous = null;

    protected bool $listens = false;

    /**
     * Puts this in front of the application's error handler. Once: calling it again changes nothing.
     */
    public function listen(): void
    {
        if ($this->listens || config('cbx.warnings', 'log') === 'throw') {
            return;
        }

        $this->listens = true;
        $this->previous = \set_error_handler(fn (int $level, string $message, string $file = '', int $line = 0): bool => $this->handle($level, $message, $file, $line));
    }

    /**
     * @return bool true: taken care of; false: PHP's own handling
     */
    public function handle(int $level, string $message, string $file = '', int $line = 0): bool
    {
        if (($level & static::LEVELS) === 0 || !$this->isOfCbx($file)) {
            return ($this->previous === null) ? false : (bool) ($this->previous)($level, $message, $file, $line);
        }

        // Silenced with @, or a level the application does not report: nothing to write either
        if ((\error_reporting() & $level) !== 0) {
            $this->note($message, $file, $line);
        }

        return true;
    }

    /**
     * @param string $file The file PHP names for the warning: the one that called, for a function of PHP's own
     */
    protected function isOfCbx(string $file): bool
    {
        return app(CbxFiles::class)->has($file);
    }

    protected function note(string $message, string $file, int $line): void
    {
        Log::warning('CBX: ' . $message, ['file' => $file, 'line' => $line]);
    }
}
