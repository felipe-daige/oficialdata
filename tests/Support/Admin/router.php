<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath(__DIR__.'/../../../public'.rawurldecode($path));
$public = realpath(__DIR__.'/../../../public');
if ($path !== '/' && $file && str_starts_with($file, $public.'/') && is_file($file) && ! str_ends_with($file, '.php')) {
    return false;
}
define('LARAVEL_START', microtime(true));
$app = require __DIR__.'/bootstrap.php';
config(['app.asset_url' => 'http://'.$_SERVER['HTTP_HOST'], 'app.url' => 'http://'.$_SERVER['HTTP_HOST']]);
Illuminate\Support\Facades\URL::useAssetOrigin('http://'.$_SERVER['HTTP_HOST']);
Illuminate\Support\Facades\URL::forceRootUrl('http://'.$_SERVER['HTTP_HOST']);
$app->handleRequest(Illuminate\Http\Request::capture());
