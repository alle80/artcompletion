<?php

declare(strict_types=1);

namespace Alle80\ArtCompletion\Console\Concerns;

use Illuminate\Support\Str;

trait ResolvesCompletionPaths
{
    /**
     * Resolve the current user home directory.
     */
    private function homeDirectory(): ?string
    {
        $home = getenv('HOME');

        if (! is_string($home) || $home === '') {
            $home = $_SERVER['HOME'] ?? null;
        }

        return is_string($home) && $home !== '' ? rtrim($home, '/') : null;
    }

    /**
     * Unique per-project suffix for the installed completion file, so multiple
     * Laravel projects can install the script without overwriting each other.
     */
    private function projectSlug(): string
    {
        $slug = Str::slug(basename($this->laravel->basePath()));

        return $slug !== '' ? $slug : substr(md5($this->laravel->basePath()), 0, 8);
    }

    /**
     * Name of the zsh completion function (and file) for this project.
     */
    private function completionFunction(): string
    {
        return '_art-'.$this->projectSlug();
    }

    /**
     * Directory holding the installed per-project completion scripts.
     */
    private function completionsDirectory(string $home): string
    {
        return $home.'/.zsh/completions';
    }

    /**
     * Default path of the generated completion manifest.
     */
    private function manifestPath(): string
    {
        return $this->laravel->bootstrapPath('cache/artisan-completion.json');
    }
}
