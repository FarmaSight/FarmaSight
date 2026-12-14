<?php

use Illuminate\Http\Request;

// Hanya entry point paket demo Vercel yang mengaktifkan akses petugas tanpa login.
define('FARMASIGHT_PUBLIC_DEMO', true);

$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->handleRequest(Request::capture());
