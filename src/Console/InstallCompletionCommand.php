<?php

declare(strict_types=1);

namespace Alle80\ArtCompletion\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

class InstallCompletionCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'completion:install';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Install the zsh completion script into ~/.zsh/completions';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $home = $this->homeDirectory();

        if ($home === null) {
            $this->components->error('Unable to resolve the current user home directory ($HOME).');

            return self::FAILURE;
        }

        if (! is_file($this->laravel->bootstrapPath('cache/artisan-completion.json'))) {
            $this->components->warn('Completion manifest not found, generating it first...');
            $this->call('completion:build');
        }

        $stubPath = dirname(__DIR__, 2).'/stubs/completion.zsh';

        if (! is_file($stubPath)) {
            $this->components->error(sprintf('Completion stub not found at [%s].', $stubPath));

            return self::FAILURE;
        }

        $targetDirectory = $home.'/.zsh/completions';

        if (! is_dir($targetDirectory) && ! @mkdir($targetDirectory, 0755, true) && ! is_dir($targetDirectory)) {
            $this->components->error(sprintf('Unable to create directory [%s].', $targetDirectory));

            return self::FAILURE;
        }

        $completionFunction = '_art-'.$this->projectSlug();
        $targetPath = $targetDirectory.'/'.$completionFunction;

        if (! @copy($stubPath, $targetPath)) {
            $this->components->error(sprintf('Unable to copy the completion script to [%s].', $targetPath));

            return self::FAILURE;
        }

        @chmod($targetPath, 0644);

        $this->components->info(sprintf('Completion script installed at [%s].', $targetPath));

        if (! $this->ensureZshrcIsConfigured($home, $completionFunction)) {
            return self::FAILURE;
        }

        $this->components->info('Reload zsh to activate it (e.g. `exec zsh`) — delete ~/.zcompdump* first if the completion does not show up.');

        return self::SUCCESS;
    }

    /**
     * Make sure ~/.zshrc registers the completions directory, runs compinit
     * after it, and force-binds the services to the completion function.
     */
    private function ensureZshrcIsConfigured(string $home, string $completionFunction): bool
    {
        $zshrcPath = $home.'/.zshrc';
        $contents = is_file($zshrcPath) ? (string) file_get_contents($zshrcPath) : '';

        $fpathLine = 'fpath=($HOME/.zsh/completions $fpath)';
        $compinitLine = 'autoload -Uz compinit && compinit';

        $missing = [];

        if (! str_contains($contents, '.zsh/completions')) {
            $missing[] = $fpathLine;
        }

        if (! str_contains($contents, 'compinit')) {
            $missing[] = $compinitLine;
        } elseif ($missing !== []) {
            // fpath must be registered before compinit runs; since an existing
            // compinit call may come first, re-running it after the new fpath
            // entry keeps the ordering irrelevant.
            $missing[] = $compinitLine;
        }

        if (! str_contains($contents, 'compdef '.$completionFunction)) {
            // compinit registers #compdef services with "first definition
            // wins", so a compinit run by a framework (e.g. oh-my-zsh) before
            // this block hands php/artisan to the system _php or a plugin's
            // _artisan. An explicit compdef always overrides.
            $missing[] = 'compdef '.$completionFunction.' php artisan art';
        }

        if ($missing === []) {
            $this->components->info(sprintf('[%s] already contains the required fpath and compinit configuration.', $zshrcPath));

            return true;
        }

        $this->components->warn(sprintf('Add the following lines to [%s] (fpath must be set before compinit runs):', $zshrcPath));
        $this->components->bulletList($missing);

        if (! $this->confirm('Add these lines to your ~/.zshrc now?')) {
            $this->components->info('No changes were made to your .zshrc — add the lines above manually to enable the completion.');

            return true;
        }

        $block = PHP_EOL.'# Laravel Artisan zsh completion (alle80/artcompletion)'.PHP_EOL
            .implode(PHP_EOL, $missing).PHP_EOL;

        if (@file_put_contents($zshrcPath, $block, FILE_APPEND) === false) {
            $this->components->error(sprintf('Unable to write to [%s].', $zshrcPath));

            return false;
        }

        $this->components->info(sprintf('Configuration appended to [%s].', $zshrcPath));

        return true;
    }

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
}
