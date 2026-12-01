<?php

namespace App\Providers;

use App\Http\Responses\LoginResponse;
use App\Listeners\TrackPushNotificationDelivery;
use App\Policies\GenericPolicy;
use App\Services\DropdownCache;
use App\Services\PlantContextService;
use App\Services\UserPresenceService;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->resolving('dompdf.wrapper', function () {
            $limit = (string) config('dompdf.memory_limit', '512M');
            $current = ini_parse_quantity((string) ini_get('memory_limit'));
            $target = ini_parse_quantity($limit);
            if ($current !== -1 && $target > $current) {
                if (ini_set('memory_limit', $limit) === false) {
                    \Illuminate\Support\Facades\Log::warning('PDF memory limit could not be increased; update the hosting PHP memory_limit setting.', ['requested' => $limit]);
                }
            }
        });

        // Bind our custom LoginResponse so Fortify uses it after successful login
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);

        // Centralised plant/entity context — resolves session → user default → null.
        // Singleton per request ensures one session read + re-hydration per lifecycle.
        $this->app->singleton(PlantContextService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(NotificationSending::class, [TrackPushNotificationDelivery::class, 'sending']);
        Event::listen(NotificationSent::class, [TrackPushNotificationDelivery::class, 'sent']);
        DB::listen(function (QueryExecuted $event) {
            app(DropdownCache::class)->onQuery($event);
            app(\App\Services\ProductionReadCache::class)->onQuery($event);
            \App\Support\NavigationCache::onQuery($event);
        });

        Schema::defaultStringLength(191);

        // Define global password defaults for "strong" format
        Password::defaults(function () {
            return Password::min(8)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols();
        });

        // Grant full access only to SaaS Owner and Super Admin
        Gate::before(function ($user, $ability) {
            return $user->isSystemAdmin() ? true : null;
        });

        // Register policy guessing for automatic mapping
        Gate::guessPolicyNamesUsing(function ($modelClass) {
            $modelName = class_basename($modelClass);

            // Option to exclude specific models from automatic policy resolution
            $excludedModels = [
                // 'User',
            ];

            if (in_array($modelName, $excludedModels)) {
                return null;
            }

            $specificPolicy = 'App\\Policies\\'.$modelName.'Policy';

            if (class_exists($specificPolicy)) {
                return $specificPolicy;
            }

            // Fallback to generic policy if specific policy does not exist
            GenericPolicy::$currentModelClass = $modelClass;

            return GenericPolicy::class;
        });

        // Global Auditing Columns Standard macro
        Blueprint::macro('auditColumns', function () {
            $this->timestamp('created_at')->nullable();
            $this->foreignId('created_by')->nullable()->constrained('mm_users')->nullOnDelete();
            $this->timestamp('updated_at')->nullable();
            $this->foreignId('updated_by')->nullable()->constrained('mm_users')->nullOnDelete();
            $this->softDeletes(); // adds deleted_at
            $this->foreignId('deleted_by')->nullable()->constrained('mm_users')->nullOnDelete();
        });

        // Record last_login, ip_address, location and set login_status = true on every successful login
        Event::listen(Login::class, function (Login $event) {
            $ip = request()->ip();
            $location = 'Local / Unknown';

            // Try to resolve location for non-local IPs
            if ($ip !== '127.0.0.1' && $ip !== '::1') {
                try {
                    $response = Http::timeout(3)->get("http://ip-api.com/json/{$ip}");
                    if ($response->successful()) {
                        $data = $response->json();
                        if (($data['status'] ?? '') === 'success') {
                            $location = ($data['city'] ?? '').', '.($data['regionName'] ?? '').', '.($data['country'] ?? '');
                        }
                    }
                } catch (\Exception $e) {
                    // Fail silently, location stays as 'Local / Unknown'
                }
            }

            $event->user->forceFill([
                'last_login' => now(),
                'login_status' => true,
                'ip_address' => $ip,
                'login_location' => $location,
            ])->saveQuietly();
            if ($event->guard === 'web' && request()->hasSession()) {
                request()->session()->put('presence_login_session', request()->session()->getId());
                app(UserPresenceService::class)->record(
                    (int) $event->user->id, request()->session()->getId(), 'login', 0
                );
            }
        });

        // Set login_status = false and clear ip_address when user logs out
        Event::listen(Logout::class, function (Logout $event) {
            if ($event->user) {
                if ($event->guard === 'web' && request()->hasSession()) {
                    app(UserPresenceService::class)->logout(
                        (int) $event->user->id, request()->session()->getId(), request()->session()->get('presence_login_session')
                    );

                    return;
                }
                $event->user->forceFill([
                    'login_status' => false,
                ])->saveQuietly();
            }
        });

        // Register custom ZeptoMail HTTP API mail driver to bypass port blocks on production
        Mail::extend('zeptomail_api', function (array $config = []) {
            return new class extends AbstractTransport
            {
                protected function doSend(SentMessage $message): void
                {
                    $email = MessageConverter::toEmail($message->getOriginalMessage());

                    $token = config('mail.mailers.zeptomail_api.token');
                    $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();

                    $to = [];
                    foreach ($email->getTo() as $address) {
                        $to[] = [
                            'email_address' => [
                                'address' => $address->getAddress(),
                                'name' => $address->getName() ?: null,
                            ],
                        ];
                    }

                    $cc = [];
                    foreach ($email->getCc() as $address) {
                        $cc[] = [
                            'email_address' => [
                                'address' => $address->getAddress(),
                                'name' => $address->getName() ?: null,
                            ],
                        ];
                    }

                    $bcc = [];
                    foreach ($email->getBcc() as $address) {
                        $bcc[] = [
                            'email_address' => [
                                'address' => $address->getAddress(),
                                'name' => $address->getName() ?: null,
                            ],
                        ];
                    }

                    $payload = [
                        'from' => [
                            'address' => $from->getAddress(),
                            'name' => $from->getName() ?: config('mail.from.name', 'ModoRmc'),
                        ],
                        'to' => $to,
                        'subject' => $email->getSubject(),
                        'htmlbody' => $email->getHtmlBody() ?: $email->getTextBody(),
                    ];

                    if (! empty($cc)) {
                        $payload['cc'] = $cc;
                    }
                    if (! empty($bcc)) {
                        $payload['bcc'] = $bcc;
                    }

                    $response = Http::withHeaders([
                        'Authorization' => 'Zoho-enczapikey '.$token,
                        'Content-Type' => 'application/json',
                        'Accept' => 'application/json',
                    ])->post('https://api.zeptomail.com/v1.1/email', $payload);

                    if (! $response->successful()) {
                        throw new \Exception('ZeptoMail API send failed: '.$response->body());
                    }
                }

                public function __toString(): string
                {
                    return 'zeptomail_api';
                }
            };
        });
    }
}
