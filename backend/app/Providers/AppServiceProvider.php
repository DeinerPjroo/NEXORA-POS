<?php

namespace App\Providers;

use App\Domains\Cloud\CloudOfflineSigningCustody;
use App\Domains\Cloud\ExperimentalCloudSigningCustody;
use App\Domains\Development\HistoricalSimulation;
use App\Domains\Dining\DiningRealtime;
use App\Domains\Identity\Audit;
use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Kitchen\KitchenRealtime;
use App\Domains\Sales\CaptureDeviceRealtime;
use App\Domains\Sales\PaymentsRealtime;
use App\Domains\Tenancy\BranchAccess;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\DiningReservation;
use App\Models\DiningRoom;
use App\Models\DiningSession;
use App\Models\DiningSessionTable;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentCapture;
use App\Models\PaymentCaptureDevice;
use App\Models\PaymentVerificationRequest;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleRefund;
use App\Models\User;
use App\Policies\BranchPolicy;
use App\Policies\CatalogPolicy;
use App\Policies\RolePolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CloudOfflineSigningCustody::class, function ($app) {
            abort_unless(config('offline_commercial.custody_provider') === 'experimental_encrypted_db', 503, 'Selecciona una custodia offline explícita.');

            return $app->make(ExperimentalCloudSigningCustody::class);
        });
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(BranchAccess::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen('eloquent.created: App\\Models\\*', function (string $event, array $payload) {
            $model = $payload[0];
            $scope = HistoricalSimulation::metadata();
            if ($scope !== null && ! $model instanceof AuditLog && (int) $model->tenant_id === 1) {
                Audit::record('simulation.resource', 'SIMULADO: recurso creado por el lote historico.', User::findOrFail($scope['actor_id']), [
                    'resource_type' => $model::class, 'resource_id' => $model->getKey(), 'resource_table' => $model->getTable(),
                ]);
            }
        });
        // A historical simulation must fail before attempting external communication.
        // Ordinary requests keep their existing transports and configuration.
        foreach ([RequestSending::class, MessageSending::class, NotificationSending::class] as $event) {
            Event::listen($event, function () {
                if (HistoricalSimulation::metadata() !== null) {
                    throw new \LogicException('Comunicacion externa prohibida durante simulacion historica.');
                }
            });
        }
        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, function ($event) {
                $command = (string) $event->command;
                if (! str_starts_with($command, 'migrate') && ! in_array($command, ['db:wipe', 'db:seed'], true)) {
                    return;
                }
                $driver = config('database.default');
                if (in_array($driver, ['mysql', 'mariadb'], true)) {
                    require_once base_path('../scripts/lib/NexoraDatabaseIdentity.php');
                    $connection = DB::connection();
                    $name = $connection->getDatabaseName();
                    $test = app()->environment('testing') && getenv('NEXORA_ISOLATED_DATABASE') === $name;
                    \NexoraDatabaseIdentity::inspect($connection, $test);
                    if (! $test && in_array($command, ['migrate:fresh', 'migrate:reset', 'migrate:refresh', 'migrate:rollback', 'db:wipe', 'db:seed'], true)) {
                        throw new \LogicException('Operacion destructiva/seed no autorizada en desarrollo.');
                    }
                    if ($event->input->hasParameterOption('--database')) {
                        throw new \LogicException('No se permiten conexiones alternativas en comandos protegidos.');
                    }
                }
            });
        }

        RateLimiter::for('commercial-read', fn (Request $request) => Limit::perMinute(120)->by('commercial-read:'.$request->ip()));
        RateLimiter::for('commercial-challenge', fn (Request $request) => Limit::perMinute(20)->by('commercial-challenge:'.$request->ip()));
        RateLimiter::for('commercial-inquiry', fn (Request $request) => [Limit::perMinute(5)->by('commercial-submit:'.$request->ip()), Limit::perHour(20)->by('commercial-hour:'.$request->ip())]);
        RateLimiter::for('cloud-login', fn (Request $request) => [Limit::perMinute(5)->by('identity:'.hash('sha256', mb_strtolower((string) $request->input('email')).'|'.$request->ip())), Limit::perMinute(20)->by('ip:'.$request->ip())]);

        foreach ([PaymentVerificationRequest::class, PaymentCapture::class, PaymentCaptureDevice::class, Payment::class, CashSession::class] as $model) {
            $model::saved([PaymentsRealtime::class, 'changed']);
        }
        foreach ([PaymentCapture::class, PaymentCaptureDevice::class] as $model) {
            $model::saved([CaptureDeviceRealtime::class, 'changed']);
        }
        KitchenTicket::saved([KitchenRealtime::class, 'changed']);
        foreach ([DiningSession::class, DiningSessionTable::class, DiningTable::class, DiningRoom::class, DiningReservation::class, Order::class, Sale::class, Payment::class, SaleRefund::class, KitchenTicket::class] as $model) {
            $model::saved([DiningRealtime::class, 'changed']);
        }
        if (config('local_server.identity_experiment') && getenv('NEXORA_BLOCK_EXTERNAL_HTTP') === '1') {
            app(LocalIdentity::class)->guard();
            Http::preventStrayRequests();
        }
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Category::class, CatalogPolicy::class);
        Gate::policy(Product::class, CatalogPolicy::class);
        foreach (array_keys(PermissionCatalog::ALL) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
        RateLimiter::for('login', function (Request $request) {
            return [
                Limit::perMinute(20)->by($request->ip()),
                Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
            ];
        });
        RateLimiter::for('registration', fn (Request $request) => Limit::perHour(10)->by($request->ip()));
        RateLimiter::for('payment-evidence-export', fn (Request $request) => Limit::perMinute(6)->by('payment-evidence-export:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?? $request->ip()));
        RateLimiter::for('recovery', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('local-enrollment', fn (Request $request) => [
            Limit::perMinute(5)->by('local-enrollment:'.$request->path().':'.$request->ip()),
            Limit::perMinute(5)->by('local-enrollment-request:'.$request->path().':'.hash('sha256', (string) $request->input('id'))),
        ]);
        RateLimiter::for('local-enrollment-status', fn (Request $request) => Limit::perMinute(30)->by('local-enrollment-status:'.$request->ip()));
        RateLimiter::for('credentials', fn (Request $request) => Limit::perMinute(5)->by('credentials:'.$request->user()->id));
        RateLimiter::for('mfa-manage', fn (Request $request) => Limit::perMinute(5)->by('mfa-manage:'.$request->user()->id));
        RateLimiter::for('mfa-challenge', fn (Request $request) => [
            Limit::perMinute(5)->by('mfa-challenge:'.($request->session()->get('mfa_pending_login.user_id') ?? $request->ip())),
            Limit::perMinute(20)->by('mfa-ip:'.$request->ip()),
        ]);
        RateLimiter::for('verification', fn (Request $request) => Limit::perMinute(3)->by('verification:'.$request->user()->id));
        RateLimiter::for('verification-confirm', fn (Request $request) => Limit::perMinute(10)->by('verification-confirm:'.$request->user()->id));
        RateLimiter::for('unlock', fn (Request $request) => [
            Limit::perMinute(5)->by('unlock:'.$request->user()->id),
            Limit::perMinute(20)->by('unlock-ip:'.$request->ip()),
        ]);
        ResetPassword::createUrlUsing(fn ($user, $token) => config('nexora.frontend_url').'/restablecer?token='.$token.'&email='.urlencode($user->email));
        VerifyEmail::createUrlUsing(function ($user) {
            $signed = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60),
                ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())], absolute: false);

            return config('nexora.frontend_url').'/verificar-correo?verificacion='.rawurlencode($signed);
        });
        VerifyEmail::toMailUsing(fn ($user, $url) => (new MailMessage)
            ->subject('Verifica tu correo en Nexora POS')->greeting('Hola, '.$user->name.'.')
            ->line('Confirma el correo asociado a tu cuenta. Este enlace vence en 60 minutos.')
            ->action('Verificar mi correo', $url)->line('Si no solicitaste este enlace, puedes ignorar este mensaje.'));
    }
}
