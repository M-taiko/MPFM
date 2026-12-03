<?php

// Always isolate tests, including invocations with an inherited DATABASE URL or cached config.
$testViewPath = sys_get_temp_dir().'/mpfm-test-views-'.getmypid();
if (! is_dir($testViewPath)) {
    mkdir($testViewPath, 0700, true);
}
foreach (['VIEW_COMPILED_PATH' => $testViewPath, 'APP_ENV' => 'testing', 'APP_URL' => 'http://localhost', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'APP_CONFIG_CACHE' => sys_get_temp_dir().'/mpfm-test-config-'.getmypid().'.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
require dirname(__DIR__).'/vendor/autoload.php';
