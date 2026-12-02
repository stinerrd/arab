<?php

declare(strict_types=1);

// Composer — только PHPUnit и классы тестов; боевой код грузится своей
// автозагрузкой, как на проде.
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/bootstrap.php';
