<?php

namespace App\Support;

use App\Models\User;

/**
 * Side menu of the management screens (DEC-025 design): three modules, each entry shown only when the route's own
 * permission allows it. Hiding an entry is not access control; every route keeps its middleware.
 */
final class BackofficeMenu
{
    /** @var array<string, bool> Abilities already checked while building the current menu. */
    private static array $checked = [];

    /** Entry: label, icon, route, abilities, active route patterns and, for installation lists, the kind. */
    private const MODULES = [
        'manage' => [
            ['Início', 'ChartSpline', 'home', [], ['home']],
            ['Produtos', 'ShoppingBag', [
                ['Catálogo', 'pos.catalog', ['catalog.read'], ['pos.catalog', 'pos.catalog.edit']],
                ['Stock por lote', 'erp.stock', ['erp.access', 'stock.read'], ['erp.stock']],
                ['Movimentos de stock', 'erp.movements', ['erp.access', 'stock.read'], ['erp.movements']],
                ['Contagens', 'erp.counts', ['erp.access', 'stock.read'], ['erp.counts', 'erp.counts.show']],
                ['Receitas', 'erp.recipes', ['erp.access', 'erp.recipes'], ['erp.recipes', 'erp.recipes.show']],
                ['Produção', 'erp.production', ['erp.access', 'production.manage'], ['erp.production', 'erp.production.show']],
            ]],
            ['Compras', 'Truck', [
                ['Compras', 'erp.purchases', ['erp.access', 'erp.purchases'], ['erp.purchases', 'erp.purchases.*']],
                ['Fornecedores', 'erp.suppliers', ['erp.access', 'purchases.manage'], ['erp.suppliers']],
            ]],
            ['Clientes', 'Users', [
                ['Clientes', 'erp.customers', ['erp.access', 'erp.customers'], ['erp.customers', 'erp.customers.show']],
                ['Cotações e encomendas', 'erp.b2b', ['erp.access', 'b2b.manage'], ['erp.b2b', 'erp.quotations.*', 'erp.orders.*']],
            ]],
            ['Finanças', 'FileText', [
                ['Resumo', 'erp.finance', ['erp.access', 'erp.finance'], ['erp.finance']],
                ['Faturas emitidas', 'erp.invoices', ['invoices.read'], ['erp.invoices', 'erp.invoices.show']],
                ['Contas a pagar', 'erp.payables', ['erp.access', 'erp.finance'], ['erp.payables', 'erp.payables.show']],
                ['Reconciliação', 'erp.reconciliation', ['erp.access', 'payments.reconcile'], ['erp.reconciliation']],
            ]],
            ['Relatórios', 'ChartColumn', 'erp.reports', ['erp.access', 'reports.read'], ['erp.reports']],
        ],
        'till' => [
            ['Cozinha', 'ChefHat', 'kds.index', ['kitchen.prepare'], []],
            ['Movimentos de caixa', 'CalendarDays', 'pos.cash', ['cash.read'], []],
            ['Dispositivos', 'Laptop', 'adm.installation.index', ['devices.manage'], ['adm.installation.*', 'adm.devices.*'], 'devices'],
            ['Impressoras', 'Printer', 'adm.printers.index', ['devices.manage'], ['adm.printers.*']],
            ['Salões', 'Grid3X3', 'adm.installation.index', ['settings.manage'], ['adm.installation.*'], 'halls'],
            ['Mesas', 'Grid2X2', 'adm.installation.index', ['settings.manage'], ['adm.installation.*'], 'tables'],
            ['QR das mesas', 'QrCode', 'adm.qr.index', ['settings.manage'], ['adm.qr.*']],
            ['Zonas de entrega', 'MapPin', 'adm.installation.index', ['settings.manage'], ['adm.installation.*'], 'zones'],
            ['TVs', 'Monitor', 'adm.tvs.index', ['signage.manage'], ['adm.tvs.*']],
        ],
        'admin' => [
            ['Visão geral', 'LayoutDashboard', 'adm.index', ['adm.access'], ['adm.index']],
            ['Equipa e acessos', 'Users', 'adm.users.index', ['identity.users.manage'], ['adm.users.*']],
            ['Locais de stock', 'Boxes', 'adm.installation.index', ['settings.manage'], ['adm.installation.*'], 'locations'],
            ['Faturação', 'ReceiptText', 'adm.invoicing', ['settings.manage'], ['adm.invoicing']],
            ['Configurações', 'Settings', 'adm.settings', ['settings.manage'], ['adm.settings']],
            ['Auditoria', 'History', 'adm.audit.index', ['audit.read'], ['adm.audit.*']],
            ['Diagnóstico', 'ListChecks', 'adm.diagnosis', ['settings.manage'], ['adm.diagnosis']],
        ],
    ];

    /** Shortcuts of the «Criar» button: label, icon, route, ability and route parameter or fragment. */
    private const CREATE = [
        ['Novo produto', 'ShoppingBag', 'pos.catalog', ['catalog.manage'], '#novo-produto'],
        ['Nova compra', 'Truck', 'erp.purchases.create', ['erp.access', 'purchases.manage'], null],
        ['Criar utilizador', 'UserRound', 'adm.users.create', ['identity.users.manage'], null],
        ['Criar mesa', 'Grid2X2', 'adm.installation.create', ['settings.manage'], 'tables'],
        ['Criar dispositivo', 'Laptop', 'adm.installation.create', ['devices.manage'], 'devices'],
    ];

    /**
     * @return array{module: string, title: ?string, parent: ?string, items: list<array<string, mixed>>, modules: array<string, string>, create: list<array<string, string>>}
     */
    public static function for(User $user): array
    {
        self::$checked = [];
        $sections = [];
        $current = ['module' => 'manage', 'title' => null, 'parent' => null];
        foreach (self::MODULES as $module => $entries) {
            foreach ($entries as $entry) {
                $children = is_array($entry[2]) ? $entry[2] : null;
                $items = [];
                foreach ($children ?? [[$entry[0], $entry[2], $entry[3], $entry[4], $entry[5] ?? null]] as $child) {
                    [$label, $route, $abilities, $patterns] = $child;
                    $kind = $child[4] ?? null;
                    if (! self::allowed($user, $abilities) || ($route === 'pos.cash' && ! session()->has('pos_terminal'))) {
                        continue;
                    }
                    $active = $patterns !== [] && request()->routeIs(...$patterns) && ($kind === null || request()->route('kind', 'devices') === $kind);
                    if ($active) {
                        $current = ['module' => $module, 'title' => $label, 'parent' => $children ? $entry[0] : null];
                    }
                    $items[] = ['label' => $label, 'url' => route($route, $kind ? [$kind] : []), 'active' => $active];
                }
                if ($items === []) {
                    continue;
                }
                $sections[$module][] = $children
                    ? ['label' => $entry[0], 'icon' => $entry[1], 'children' => $items, 'active' => collect($items)->contains('active', true)]
                    : ['icon' => $entry[1], 'children' => null] + $items[0];
            }
        }

        return $current + [
            'items' => $sections[$current['module']] ?? [],
            'modules' => array_filter([
                'manage' => route('home'),
                'till' => match (true) {
                    self::allowed($user, ['adm.access', 'devices.manage']) => route('adm.installation.index', 'devices'),
                    self::allowed($user, ['cash.read']) => route('pos.index'),
                    default => null,
                },
                'phone' => self::allowed($user, ['orders.create']) ? route('mvl.index') : null,
                'admin' => self::allowed($user, ['adm.access']) ? route('adm.index') : null,
            ]),
            'create' => self::create($user),
        ];
    }

    /** @return list<array<string, string>> */
    private static function create(User $user): array
    {
        $links = [];
        foreach (self::CREATE as [$label, $icon, $route, $abilities, $target]) {
            if (self::allowed($user, $abilities)) {
                $links[] = ['label' => $label, 'icon' => $icon, 'url' => str_starts_with((string) $target, '#') ? route($route).$target : route($route, $target ? [$target] : [])];
            }
        }

        return $links;
    }

    /** @param list<string> $abilities */
    private static function allowed(User $user, array $abilities): bool
    {
        foreach ($abilities as $ability) {
            if (! (self::$checked[$ability] ??= $user->can($ability))) {
                return false;
            }
        }

        return true;
    }
}
