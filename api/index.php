<?php

// Cegah Symfony/Laravel memangkas prefix "/api" karena SCRIPT_NAME=/api/index.php di Vercel
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';

// Entrypoint serverless Vercel untuk Laravel 13 (PHP 8.4)
$tmpStorage = '/tmp/storage';
foreach ([
    $tmpStorage,
    $tmpStorage.'/app',
    $tmpStorage.'/framework/cache/data',
    $tmpStorage.'/framework/sessions',
    $tmpStorage.'/framework/views',
    $tmpStorage.'/logs',
    '/tmp/views',
] as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

require __DIR__.'/../public/index.php';
