<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Support;

use Rovexo\CbxLaravel\CbxServiceProvider;

/**
 * What the addresses of CBX's scripts and styles carry after the version, so that a browser fetches them again
 * when they have changed: `…/configurator.js?version=4.2.0-3f9a1c2e`.
 *
 * The version alone changes with a release of CBX. Between two releases the files change too: a store's own
 * scripts and styles with every deployment, and on a development checkout the component itself with every
 * commit. So:
 * - `cbx.release` (CBX_RELEASE) names it: a build number, a commit, a date. A deployment sets it.
 * - Without it, where the component is a checkout (a development site, a package installed from source): the
 *   commit the checkout is on. Nobody has to bump a number by hand.
 * - Otherwise nothing: the version is enough.
 *
 * CBX asks through its hook for customizations, the function getReleaseNumber(); offer() declares it where there
 * is a release to tell and the store's own files did not declare it. `cbx.release` set to false leaves the
 * function to them altogether.
 */
class Release
{
    protected ?string $read = null;

    public function get(): string
    {
        $named = config('cbx.release');

        if (\is_string($named) || \is_int($named)) {
            $named = \preg_replace('/[^A-Za-z0-9._-]/', '', (string) $named) ?? '';

            if ($named !== '') {
                return $named;
            }
        }

        return $this->read ??= $this->readCheckout();
    }

    /**
     * What the address of one of the host package's own scripts or styles carries (resources/assets/<name>): the
     * package's version and when the file was written, so that a browser fetches it again after an update of the
     * package and, on a development checkout, after every change.
     */
    public function getHostFileVersion(string $name): string
    {
        $file = \dirname(__DIR__, 2) . '/resources/assets/' . \ltrim($name, '/');
        $written = \is_file($file) ? \filemtime($file) : false;

        return CbxServiceProvider::VERSION . (($written === false) ? '' : '-' . \dechex($written));
    }

    /**
     * Declares getReleaseNumber() for CBX, unless it is there, the configuration says no, or there is nothing
     * to tell: CBX puts a hyphen and the function's answer after the version, also when the answer is empty.
     */
    public function offer(): void
    {
        if (config('cbx.release') !== false && !\function_exists('getReleaseNumber') && $this->get() !== '') {
            require __DIR__ . '/release-function.php';
        }
    }

    /**
     * @return string The first eight characters of the commit a checkout of the component is on; '' where the
     *                component is no checkout (a package as Composer unpacks it) or it cannot be read
     */
    protected function readCheckout(): string
    {
        // The folder itself, not a link to it (Composer links a package of a path repository into vendor/): what
        // the file `.git` of a submodule names is relative to the real folder
        $checkout = \realpath(Value::text(config('cbx.component_dir')));
        $folder = ($checkout === false) ? '' : $this->getGitFolder(\rtrim($checkout, '/'));

        if ($folder === '') {
            return '';
        }

        $head = \trim($this->readFile($folder . '/HEAD'));

        if (\str_starts_with($head, 'ref: ')) {
            $head = $this->readReference($folder, \trim(\substr($head, 5)));
        }

        return (\preg_match('/^[0-9a-f]{40,64}$/', $head) === 1) ? \substr($head, 0, 8) : '';
    }

    /**
     * @return string The folder git keeps the checkout in: `.git` itself, or what the file `.git` of a submodule
     *                or a worktree names; '' when there is none here
     */
    protected function getGitFolder(string $checkout): string
    {
        $git = $checkout . '/.git';

        if (\is_dir($git)) {
            return $git;
        }

        $named = \trim($this->readFile($git));

        if (!\str_starts_with($named, 'gitdir: ')) {
            return '';
        }

        return $this->resolve(\trim(\substr($named, 8)), $checkout);
    }

    /**
     * The commit of a branch: its own file, or its line in packed-refs. A worktree keeps both in the folder
     * its file `commondir` names.
     */
    protected function readReference(string $folder, string $reference): string
    {
        if (\preg_match('#^refs/[A-Za-z0-9._/-]+$#', $reference) !== 1 || \str_contains($reference, '..')) {
            return '';
        }

        $common = \trim($this->readFile($folder . '/commondir'));
        $folders = \array_unique(\array_filter([$folder, ($common === '') ? '' : $this->resolve($common, $folder)]));

        foreach ($folders as $one) {
            $commit = \trim($this->readFile($one . '/' . $reference));

            if ($commit !== '') {
                return $commit;
            }
        }

        foreach ($folders as $one) {
            foreach (\explode("\n", $this->readFile($one . '/packed-refs')) as $line) {
                if (\str_ends_with($line, ' ' . $reference)) {
                    return \trim(\substr($line, 0, -\strlen($reference)));
                }
            }
        }

        return '';
    }

    /**
     * @return string The folder a path names, relative to another folder or on its own; '' when it is not there
     */
    protected function resolve(string $path, string $from): string
    {
        $folder = \str_starts_with($path, '/') ? $path : $from . '/' . $path;

        return \is_dir($folder) ? \rtrim($folder, '/') : '';
    }

    protected function readFile(string $path): string
    {
        if (!\is_file($path) || !\is_readable($path)) {
            return '';
        }

        $content = \file_get_contents($path, false, null, 0, 1048576);

        return \is_string($content) ? $content : '';
    }
}
