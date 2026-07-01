<?php

declare(strict_types=1);

namespace Alle80\ArtCompletion;

use Alle80\ArtCompletion\Console\GenerateCompletionCommand;
use Alle80\ArtCompletion\Console\InstallCompletionCommand;
use Alle80\ArtCompletion\Console\UninstallCompletionCommand;
use Illuminate\Support\ServiceProvider;

class ArtisanCompletionServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the package services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerateCompletionCommand::class,
                InstallCompletionCommand::class,
                UninstallCompletionCommand::class,
            ]);
        }
    }
}
