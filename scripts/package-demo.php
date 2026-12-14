<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

chdir(dirname(__DIR__));
require 'vendor/autoload.php';

$target = __DIR__.'/../.vercel-package';
if (file_exists($target)) {
    throw new RuntimeException('Gunakan folder build yang bersih. Pindahkan .vercel-package lama terlebih dahulu.');
}

function copyDemoFiles(string $source, string $destination): void
{
    if (is_dir($source)) {
        if (! is_dir($destination)) {
            mkdir($destination, 0755, true);
        }
        foreach (new FilesystemIterator($source) as $file) {
            copyDemoFiles($file->getPathname(), $destination.'/'.$file->getFilename());
        }

        return;
    }
    if (! copy($source, $destination)) {
        throw new RuntimeException("Gagal menyalin $source.");
    }
}

foreach (['database', 'api', 'bootstrap/cache', 'resources/views', 'public', 'storage/framework/views'] as $directory) {
    mkdir("$target/$directory", 0755, true);
}
foreach (['app', 'config', 'routes', 'resources/views', 'bootstrap/app.php', 'bootstrap/providers.php',
    'artisan', 'composer.json', 'composer.lock', 'public/build', 'public/icons', 'public/manifest.webmanifest',
    'public/favicon.ico', 'public/robots.txt'] as $path) {
    copyDemoFiles($path, "$target/$path");
}
copyDemoFiles('scripts/demo-entry.php', "$target/api/index.php");
copyDemoFiles('scripts/vercel-demo.json', "$target/vercel.json");
touch("$target/bootstrap/cache/.gitkeep");
touch("$target/storage/framework/views/.gitkeep");

$database = "$target/database/demo.sqlite";
touch($database);
foreach ([
    'APP_ENV' => 'production',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => realpath($database),
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'cookie',
] as $key => $value) {
    $_SERVER[$key] = $_ENV[$key] = $value;
}

$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== realpath($database)) {
    throw new RuntimeException('Konfigurasi database berbeda. Jalankan php artisan config:clear sebelum membuat paket.');
}
foreach (['migrate' => ['--force' => true], 'farmasight:seed-demo' => [],
    'farmasight:run-associations' => [], 'farmasight:run-backtest' => []] as $command => $options) {
    if (Artisan::call($command, $options) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
}
User::create([
    'name' => 'Petugas Demo',
    'email' => 'petugas@example.invalid',
    'password' => bin2hex(random_bytes(32)),
]);
echo "Paket demo siap di .vercel-package\n";
