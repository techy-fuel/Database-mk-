<?php

namespace App\Providers;

use App\Listeners\RecordSecurityEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // On shared hosting the web folder lies apart from the application.
        if (config('app.public_path')) {
            $this->app->usePublicPath(config('app.public_path'));
        }
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());
        Password::defaults(fn () => Password::min(12)->letters()->numbers());
        Event::subscribe(RecordSecurityEvents::class);
    }
}
