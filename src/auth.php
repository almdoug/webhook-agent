<?php
require_once __DIR__ . '/config.php';

session_start();

function isAuthenticated(): bool {
    return isset($_SESSION['admin']) && $_SESSION['admin'] === true;
}

function requireAuth(): void {
    if (!isAuthenticated()) {
        header('Location: /admin/login');
        exit;
    }
}

function doLogin(string $password): bool {
    if (hash_equals(ADMIN_PASSWORD, $password)) {
        $_SESSION['admin'] = true;
        return true;
    }
    return false;
}

function doLogout(): void {
    session_destroy();
    header('Location: /admin/login');
    exit;
}
