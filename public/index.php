<?php
declare(strict_types=1);

use App\Bootstrap;
use App\Http\Kernel;
use App\Http\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

// Load .env when present (local/dev); in Docker, env comes from compose.
if (file_exists(dirname(__DIR__) . '/.env')) {
    Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
}

/** Front controller: build the app, handle one request, emit the response. */
$kernel = Bootstrap::container()->get(Kernel::class);
$kernel->handle(Request::fromGlobals())->send();
