<?php

namespace App\Providers;

use App\Domain\Messaging\Contracts\MessageGateway;
use App\Domain\Messaging\Gateways\LogMessageGateway;
use App\Domain\Messaging\Gateways\TwilioMessageGateway;
use App\Domain\Visits\Contracts\AttachmentScanner;
use App\Domain\Visits\Support\ClamAvAttachmentScanner;
use App\Domain\Visits\Support\HeuristicAttachmentScanner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AttachmentScanner::class, fn (): AttachmentScanner => match ((string) config('naturepest.attachments.scanner', 'heuristic')) {
            'clamav' => $this->app->make(ClamAvAttachmentScanner::class),
            default => $this->app->make(HeuristicAttachmentScanner::class),
        });
        $this->app->bind(MessageGateway::class, fn (): MessageGateway => match ((string) config('naturepest.messaging.driver', 'log')) {
            'twilio' => $this->app->make(TwilioMessageGateway::class),
            default => $this->app->make(LogMessageGateway::class),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
