<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $roles = ['admin' => 'Administrador', 'manager' => 'Gerente', 'cashier' => 'Caixa', 'waiter' => 'Garçom', 'kitchen' => 'Cozinha', 'stock' => 'Stock', 'finance' => 'Financeiro'];
            foreach ($roles as $code => $name) {
                DB::table('roles')->insertOrIgnore(['code' => $code, 'name' => $name]);
            }
            $grants = [
                'identity.users.manage' => ['admin'], 'identity.permissions.manage' => ['admin'], 'settings.manage' => ['admin'],
                'devices.manage' => ['admin'], 'audit.read' => ['admin', 'manager'], 'audit.export' => ['admin'],
                'catalog.read' => array_keys($roles), 'catalog.manage' => ['stock', 'manager'], 'prices.change' => ['manager', 'admin'],
                'cash.open.request' => ['cashier'], 'cash.close.request' => ['cashier'], 'cash.authorize' => ['manager'], 'cash.read' => ['cashier', 'manager', 'finance'],
                'orders.create' => ['cashier', 'waiter'], 'orders.qr.approve' => ['cashier', 'waiter'], 'orders.transfer' => ['waiter', 'manager'],
                'sales.confirm' => ['cashier'], 'payments.record' => ['cashier'], 'payments.verify' => ['cashier'],
                'payments.reconcile' => ['manager', 'finance'], 'sales.reverse.approve' => ['manager'], 'refunds.execute' => ['cashier'],
                'kitchen.prepare' => ['kitchen'], 'stock.read' => ['stock', 'kitchen', 'manager'], 'stock.receive' => ['stock'],
                'stock.transfer' => ['stock'], 'stock.count' => ['stock'], 'stock.adjust.approve' => ['manager'], 'stock.shortage.approve' => ['manager'],
                'purchases.manage' => ['stock'], 'purchases.approve' => ['manager'], 'production.manage' => ['kitchen', 'manager'],
                'customers.manage' => ['cashier', 'finance', 'manager'], 'b2b.manage' => ['manager', 'finance'], 'credit.approve' => ['manager'],
                'expenses.manage' => ['finance'], 'expenses.approve' => ['manager'], 'reports.read' => ['manager', 'finance'],
                'reports.export' => ['manager', 'finance'], 'signage.manage' => ['admin'], 'operations.restore' => ['admin'],
            ];
            foreach ($grants as $permission => $codes) {
                DB::table('permissions')->insertOrIgnore(['code' => $permission, 'name' => $permission]);
                $id = DB::table('permissions')->where('code', $permission)->value('id');
                foreach ($codes as $role) {
                    DB::table('permission_role')->insertOrIgnore([
                        'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'permission_id' => $id,
                    ]);
                }
            }
        });
    }
}
