<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// bootEnv() sets APP_DEBUG to '1' or '0'.
if ((bool) $_SERVER['APP_DEBUG']) {
    umask(0000);
}
