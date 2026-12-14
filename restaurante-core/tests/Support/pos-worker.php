<?php

use App\Actions\Pos\CashRegister;
use App\Actions\Pos\Kitchen;
use App\Actions\Pos\Payments;
use App\Actions\Pos\Refunds;
use App\Actions\Pos\TableService;
use App\Models\User;
use App\Support\PosTerminal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Executed only by the MySQL concurrency tests. Input travels over stdin, never process arguments.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing');
$app->make(Kernel::class)->bootstrap();
$config = config('database.connections.mysql');
if (config('database.default') !== 'mysql' || ! str_ends_with($config['database'], '_test') || $config['url']) {
    throw new RuntimeException('Isolated MySQL test database required.');
}
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$actor = User::findOrFail($input['actor_id']);
$terminal = new PosTerminal($input['device_id'], $input['fingerprint'], $input['kind'] ?? 'POS');
echo json_encode(['ready' => true, 'connection' => DB::selectOne('SELECT CONNECTION_ID() AS id')->id])."\n";
flush();
try {
    $action = match ($input['action']) {
        'open' => [app(CashRegister::class), 'open'],
        'payment' => [app(Payments::class), 'record'],
        'verify' => [app(Payments::class), 'verify'],
        'refund' => [app(Refunds::class), 'request'],
        'confirm-refund' => [app(Refunds::class), 'confirm'],
        'table-open' => [app(TableService::class), 'open'],
        'table-sell' => [app(TableService::class), 'sell'],
        'table-transfer' => [app(TableService::class), 'transfer'],
        'kds-start' => [app(Kitchen::class), 'start'],
    };
    $result = $action($actor, $terminal, $input['data']);
    echo json_encode(['status' => 200, 'result' => $result])."\n";
} catch (HttpException $exception) {
    echo json_encode(['status' => $exception->getStatusCode()])."\n";
} catch (Throwable $exception) {
    echo json_encode(['status' => 500, 'error_class' => get_class($exception)])."\n";
}
