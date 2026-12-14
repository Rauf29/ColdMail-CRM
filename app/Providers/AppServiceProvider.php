<?php

namespace App\Providers;

use App\Services\Mailboxes\MailboxManagerService;
use App\Services\Mailboxes\MailboxProviderInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MailboxProviderInterface::class, MailboxManagerService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
