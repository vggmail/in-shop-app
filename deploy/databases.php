<?php

/**
 * For the backup in deploy/server.sh: prints the central database and the database of every cafe,
 * and writes the login for mysqldump to the given file (so the password is in no command line).
 */

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$login = config('database.connections.mysql');
$quote = fn ($value) => '"'.addcslashes((string) $value, '\\"').'"';
$lines = ['[client]', 'user='.$quote($login['username']), 'password='.$quote($login['password'])];
$lines[] = $login['unix_socket'] ? 'socket='.$quote($login['unix_socket']) : 'host='.$quote($login['host'])."\nport=".(int) $login['port'];
file_put_contents($argv[1], implode("\n", $lines)."\n");

$existing = array_column(DB::connection('mysql')->select('SELECT SCHEMA_NAME AS name FROM information_schema.SCHEMATA'), 'name');
$names = Tenant::on('mysql')->withoutGlobalScopes()->whereNotIn('subdomain', ['localhost', '127', 'www'])->get()
    ->map(fn ($cafe) => app(TenantManager::class)->databaseNameFor($cafe))
    ->prepend($login['database'])->unique()
    ->filter(fn ($name) => in_array(strtolower($name), array_map('strtolower', $existing), true)); // a deleted cafe may have none

echo $names->implode("\n")."\n";
