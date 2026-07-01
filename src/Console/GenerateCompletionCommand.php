<?php

declare(strict_types=1);

namespace Alle80\ArtCompletion\Console;

use Illuminate\Console\Command;
use Symfony\Component\Console\Command\Command as SymfonyCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

class GenerateCompletionCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'completion:build
                            {--path= : Write the manifest to this path instead of bootstrap/cache/artisan-completion.json}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate the JSON manifest consumed by the zsh completion script';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $application = $this->getApplication();

        if ($application === null) {
            $this->components->error('Unable to resolve the console application instance.');

            return self::FAILURE;
        }

        $commands = [];

        foreach ($application->all() as $name => $command) {
            if ($command->isHidden() || $name !== $command->getName()) {
                continue;
            }

            $commands[$name] = $this->describeCommand($command);
        }

        ksort($commands);

        $manifest = [
            'generated_at' => now()->toIso8601String(),
            'commands' => $commands,
            'global_options' => $this->optionNames($application->getDefinition()->getOptions()),
        ];

        $path = (string) ($this->option('path') ?: $this->laravel->bootstrapPath('cache/artisan-completion.json'));

        if (! $this->writeManifest($path, $manifest)) {
            return self::FAILURE;
        }

        $this->components->info(sprintf('Completion manifest for %d commands written to [%s].', count($commands), $path));

        return self::SUCCESS;
    }

    /**
     * Describe a single command for the completion manifest.
     *
     * @return array{description: string, arguments: list<string>, options: list<string>}
     */
    private function describeCommand(SymfonyCommand $command): array
    {
        $definition = $command->getNativeDefinition();

        return [
            'description' => trim((string) preg_replace('/\s+/', ' ', $command->getDescription())),
            'arguments' => array_values(array_map(
                static fn (InputArgument $argument): string => $argument->getName(),
                $definition->getArguments(),
            )),
            'options' => $this->optionNames($definition->getOptions()),
        ];
    }

    /**
     * Map option definitions to their `--name` command line form.
     *
     * @param  array<InputOption>  $options
     * @return list<string>
     */
    private function optionNames(array $options): array
    {
        return array_values(array_map(
            static fn (InputOption $option): string => '--'.$option->getName(),
            $options,
        ));
    }

    /**
     * Write the manifest JSON to disk, creating the target directory if needed.
     *
     * @param  array{generated_at: string, commands: array<string, array{description: string, arguments: list<string>, options: list<string>}>, global_options: list<string>}  $manifest
     */
    private function writeManifest(string $path, array $manifest): bool
    {
        $directory = dirname($path);

        try {
            if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
                $this->components->error(sprintf('Unable to create directory [%s].', $directory));

                return false;
            }

            $json = json_encode(
                $manifest,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            );

            if (@file_put_contents($path, $json.PHP_EOL) === false) {
                $this->components->error(sprintf('Unable to write the manifest to [%s].', $path));

                return false;
            }
        } catch (Throwable $exception) {
            $this->components->error(sprintf('Unable to write the manifest to [%s]: %s', $path, $exception->getMessage()));

            return false;
        }

        return true;
    }
}
