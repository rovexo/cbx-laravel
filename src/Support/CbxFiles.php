<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Support;

/**
 * Which files are CBX's: the component's and those of the store's customization folder. Two rules of the package
 * ask: a PHP warning raised there is logged instead of ending the page (CbxWarnings), and an exception raised
 * there with a code like 404 is CBX refusing the page, where the same code from a library is a fault
 * (CbxController).
 */
class CbxFiles
{
    /** @var list<string>|null */
    protected ?array $folders = null;

    /**
     * @param string $file The file PHP names: for a warning the one that called a function of PHP's own, for an
     *                     exception the one that made it
     */
    public function has(string $file): bool
    {
        if ($file === '') {
            return false;
        }

        foreach ($this->getFolders() as $folder) {
            if (\str_starts_with($file, $folder)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> The component's folder and the store's customization folder, each as configured and as
     *                      the file system resolves it (Composer links a path repository), with a slash at the end
     */
    public function getFolders(): array
    {
        if ($this->folders !== null) {
            return $this->folders;
        }

        $folders = [];

        foreach (['cbx.component_dir', 'cbx.customization_dir'] as $key) {
            $folder = \rtrim(Value::text(config($key)), '/');

            if ($folder === '') {
                continue;
            }

            $folders[] = $folder . '/';
            $real = \realpath($folder);

            if ($real !== false) {
                $folders[] = \rtrim($real, '/') . '/';
            }
        }

        return $this->folders = \array_values(\array_unique($folders));
    }
}
