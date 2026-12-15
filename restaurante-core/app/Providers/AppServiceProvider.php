<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Gate::before(function (User $user, string $ability, array $arguments) {
            $groups = ['erp.access' => ['stock.read', 'purchases.manage', 'purchases.approve', 'stock.receive', 'customers.manage', 'b2b.manage', 'credit.approve', 'expenses.manage', 'expenses.approve', 'payments.reconcile', 'reports.read'], 'erp.purchases' => ['purchases.manage', 'purchases.approve', 'stock.receive'], 'erp.recipes' => ['catalog.manage', 'production.manage'], 'erp.customers' => ['customers.manage', 'b2b.manage', 'credit.approve'], 'erp.finance' => ['expenses.manage', 'expenses.approve', 'payments.reconcile', 'reports.read']];
            if (isset($groups[$ability])) {
                return collect($groups[$ability])->contains(fn (string $permission) => $user->hasPermission($permission));
            }
            if ($ability === 'adm.access') {
                foreach (['identity.users.manage', 'settings.manage', 'devices.manage', 'audit.read'] as $permission) {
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
