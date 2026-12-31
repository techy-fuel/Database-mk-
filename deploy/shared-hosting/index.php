<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// The application lies in a folder "maahad" beside the web folder, never inside it.
$base = __DIR__;
do {
    $previous = $base;
    $base = dirname($base);
} while (! is_file("$base/maahad/bootstrap/app.php") && $base !== $previous);
$base .= '/maahad';
if (! is_file("$base/bootstrap/app.php")) {
    http_response_code(500);
    exit('The folder "maahad" was not found beside the web folder.');
}

if (is_file($maintenance = "$base/storage/framework/maintenance.php")) {
    require $maintenance;
}
require "$base/vendor/autoload.php";

/** @var Application $app */
$app = require_once "$base/bootstrap/app.php";
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
