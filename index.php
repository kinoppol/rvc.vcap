<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

if (!is_file(__DIR__ . '/config.php')) {
    header('Location: install.php');
    exit;
}

require APP_DIR . '/routes.php';
dispatch((string)($_GET['p'] ?? 'home'));
