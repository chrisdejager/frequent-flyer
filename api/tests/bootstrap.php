<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// bootEnv() sets APP_DEBUG to '1' or '0'.
if ((bool) $_SERVER['APP_DEBUG']) {
    umask(0000);
}

// The test env's logger writes to var/log/test.log (config/services.yaml,
// app.log_output) and cannot open it without its directory.
$logs = dirname(__DIR__).'/var/log';
if (!is_dir($logs)) {
    mkdir($logs, 0777, true);
}
