<?php

declare(strict_types=1);

namespace Alle80\ArtCompletion\Console;

use Alle80\ArtCompletion\Console\Concerns\ResolvesCompletionPaths;
use Illuminate\Console\Command;

class UninstallCompletionCommand extends Command
{
    use ResolvesCompletionPaths;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'completion:uninstall';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remove the zsh completion script, the manifest, and the related ~/.zshrc configuration';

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

        $this->removeFile($this->manifestPath(), 'completion manifest');
        $this->removeFile($this->completionsDirectory($home).'/'.$this->completionFunction(), 'completion script');

        if (! $this->cleanUpZshrc($home)) {
            return self::FAILURE;
        }

        $this->removeEmptyDirectories($home);
        $this->clearCompinitCaches($home);

        $this->components->info('Reload zsh to apply the changes (e.g. `exec zsh`).');

        return self::SUCCESS;
    }

    /**
     * Delete a file if present, reporting the outcome.
     */
    private function removeFile(string $path, string $label): void
    {
        if (! is_file($path)) {
            $this->components->info(sprintf('No %s found at [%s].', $label, $path));

            return;
        }

        if (@unlink($path)) {
            $this->components->info(sprintf('Removed the %s [%s].', $label, $path));

            return;
        }

        $this->components->warn(sprintf('Unable to remove the %s [%s] — delete it manually.', $label, $path));
    }

    /**
     * Remove (or rewire) the lines completion:install added to ~/.zshrc,
     * asking for confirmation before writing.
     */
    private function cleanUpZshrc(string $home): bool
    {
        $zshrcPath = $home.'/.zshrc';

        if (! is_file($zshrcPath)) {
            return true;
        }

        $marker = '# Laravel Artisan zsh completion (alle80/artcompletion)';
        $fpathLine = 'fpath=($HOME/.zsh/completions $fpath)';
        $compinitLine = 'autoload -Uz compinit && compinit';
        $compdefLine = 'compdef '.$this->completionFunction().' php artisan art';

        $lines = explode("\n", (string) file_get_contents($zshrcPath));

        $directoryIsEmpty = $this->completionsDirectoryIsEmpty($home);
        $replacement = $this->replacementCompdefLine($home, $lines, $compdefLine);

        $dropIndexes = [];
        $replaceIndex = null;

        foreach ($lines as $index => $line) {
            $trimmed = trim($line);

            if ($trimmed === $compdefLine) {
                if ($replacement !== null && $replaceIndex === null) {
                    $replaceIndex = $index;
                } else {
                    $dropIndexes[] = $index;
                }

                continue;
            }

            if (! $directoryIsEmpty) {
                continue;
            }

            if ($trimmed === $marker || $trimmed === $fpathLine) {
                $dropIndexes[] = $index;
            } elseif ($trimmed === $compinitLine && $this->belongsToOwnBlock($lines, $index, $marker, $fpathLine)) {
                $dropIndexes[] = $index;
            }
        }

        if ($dropIndexes === [] && $replaceIndex === null) {
            $this->components->info(sprintf('[%s] contains no completion configuration to remove.', $zshrcPath));

            return true;
        }

        $planned = array_map(
            static fn (int $index): string => 'remove: '.trim($lines[$index]),
            $dropIndexes,
        );

        if ($replaceIndex !== null) {
            $planned[] = sprintf('replace: %s -> %s', trim($lines[$replaceIndex]), $replacement);
        }

        $this->components->warn(sprintf('The following changes will be applied to [%s]:', $zshrcPath));
        $this->components->bulletList($planned);

        if (! $this->confirm('Apply these changes to your ~/.zshrc now?')) {
            $this->components->warn('No changes were made to your .zshrc — the lines above may now reference a missing completion function, remove them manually.');

            return true;
        }

        $updated = [];

        foreach ($lines as $index => $line) {
            if ($index === $replaceIndex) {
                $updated[] = $replacement;

                continue;
            }

            if (! in_array($index, $dropIndexes, true)) {
                $updated[] = $line;
            }
        }

        if (@file_put_contents($zshrcPath, implode("\n", $updated)) === false) {
            $this->components->error(sprintf('Unable to write to [%s].', $zshrcPath));

            return false;
        }

        $this->components->info(sprintf('Updated [%s].', $zshrcPath));

        return true;
    }

    /**
     * When other projects still have completion scripts installed but no other
     * compdef binding remains, keep php/artisan/art working by rebinding them
     * to one of the surviving scripts (every copy shares the same logic).
     *
     * @param  list<string>  $lines
     */
    private function replacementCompdefLine(string $home, array $lines, string $ourCompdefLine): ?string
    {
        $survivors = $this->survivingCompletionScripts($home);

        if ($survivors === []) {
            return null;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed !== $ourCompdefLine && str_starts_with($trimmed, 'compdef _art-')) {
                return null;
            }
        }

        return 'compdef '.$survivors[0].' php artisan art';
    }

    /**
     * Basenames of the per-project completion scripts still installed.
     *
     * @return list<string>
     */
    private function survivingCompletionScripts(string $home): array
    {
        $paths = glob($this->completionsDirectory($home).'/_art-*') ?: [];

        return array_values(array_map('basename', array_filter($paths, 'is_file')));
    }

    /**
     * The compinit line is generic zsh configuration: only remove it when it
     * sits directly below lines this package appended.
     *
     * @param  list<string>  $lines
     */
    private function belongsToOwnBlock(array $lines, int $index, string $marker, string $fpathLine): bool
    {
        if ($index === 0) {
            return false;
        }

        $previous = trim($lines[$index - 1]);

        return $previous === $marker || $previous === $fpathLine;
    }

    private function completionsDirectoryIsEmpty(string $home): bool
    {
        $directory = $this->completionsDirectory($home);

        if (! is_dir($directory)) {
            return true;
        }

        return array_diff(scandir($directory) ?: [], ['.', '..']) === [];
    }

    private function removeEmptyDirectories(string $home): void
    {
        $completions = $this->completionsDirectory($home);

        if (is_dir($completions) && $this->completionsDirectoryIsEmpty($home) && @rmdir($completions)) {
            $this->components->info(sprintf('Removed the empty directory [%s].', $completions));
        }

        $zshDirectory = dirname($completions);

        if (is_dir($zshDirectory) && array_diff(scandir($zshDirectory) ?: [], ['.', '..']) === [] && @rmdir($zshDirectory)) {
            $this->components->info(sprintf('Removed the empty directory [%s].', $zshDirectory));
        }
    }

    /**
     * Stale ~/.zcompdump caches would keep serving the removed compdef
     * mapping; zsh rebuilds them on the next shell start.
     */
    private function clearCompinitCaches(string $home): void
    {
        $removed = 0;

        foreach (glob($home.'/.zcompdump*') ?: [] as $path) {
            if (is_file($path) && @unlink($path)) {
                $removed++;
            }
        }

        if ($removed > 0) {
            $this->components->info(sprintf('Cleared %d compinit cache file(s) (~/.zcompdump*).', $removed));
        }
    }
}
