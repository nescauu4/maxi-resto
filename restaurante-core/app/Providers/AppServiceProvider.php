<?php

namespace App\Providers;

use App\Actions\Mvl\Customer;
use App\Actions\Printing\DirectTransport;
use App\Actions\Printing\PrintTransport;
use App\Models\User;
use App\Support\Audit;
use App\Support\OperatingMode;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PrintTransport::class, DirectTransport::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Blade::if('rehearsal', fn () => OperatingMode::rehearsing());
        // MVL-B: customers share the restaurant Wi-Fi, so limits follow each phone's session, not the shared IP (MVL-04).
        RateLimiter::for('mesa', function (Request $request) {
            $session = $request->cookie(Customer::COOKIE);

            return Limit::perMinute(30)->by(is_string($session) && $session !== '' ? 'mesa:'.hash('sha256', $session) : 'mesa-ip:'.$request->ip());
        });
        RateLimiter::for('mesa-qr', fn (Request $request) => Limit::perMinute(20)->by('qr:'.$request->ip().':'.hash('sha256', (string) $request->route('token'))));
        Gate::before(function (User $user, string $ability, array $arguments) {
            $groups = ['erp.access' => ['stock.read', 'purchases.manage', 'purchases.approve', 'stock.receive', 'customers.manage', 'b2b.manage', 'credit.approve', 'expenses.manage', 'expenses.approve', 'payments.reconcile', 'reports.read'], 'erp.purchases' => ['purchases.manage', 'purchases.approve', 'stock.receive'], 'erp.recipes' => ['catalog.manage', 'production.manage'], 'erp.customers' => ['customers.manage', 'b2b.manage', 'credit.approve'], 'erp.finance' => ['expenses.manage', 'expenses.approve', 'payments.reconcile', 'reports.read'], 'invoices.read' => ['settings.manage', 'expenses.manage', 'expenses.approve', 'payments.reconcile', 'reports.read']];
            if (isset($groups[$ability])) {
                return collect($groups[$ability])->contains(fn (string $permission) => $user->hasPermission($permission));
            }
            if ($ability === 'adm.access') {
                foreach (['identity.users.manage', 'settings.manage', 'devices.manage', 'audit.read', 'signage.manage'] as $permission) {
                    if ($user->hasPermission($permission)) {
                        return true;
                    }
                }

                return false;
            }

            return empty($arguments) ? $user->hasPermission($ability) : null;
        });
        Gate::after(function (User $user, string $ability, ?bool $result) {
            if ($result === false && in_array(request()->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                Audit::record($user, 'authorization.denied', null, ['source' => $ability]);
            }
        });
    }
}
