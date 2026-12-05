<?php

declare(strict_types=1);

namespace App\Api\Middleware {
    final class AuthMiddleware
    {
        public static function require(): array
        {
            return ['id' => 1, 'role' => $GLOBALS['vault_role']];
        }
    }
}

namespace {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    $GLOBALS['vault_role'] = $argv[1];
    $scope = $argv[2];
    $permission = $argv[3];
    $action = $argv[4];
    $db = new \PDO('sqlite::memory:');
    $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    \App\Core\Database::setInstance($db);
    $db->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY, parent_id INTEGER)');
    $db->exec('INSERT INTO organizations VALUES (1, NULL), (2, NULL)');
    $db->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, is_active INTEGER)');
    $db->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT)');
    $db->exec('CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER)');
    $db->exec('CREATE TABLE user_access_grants (id INTEGER PRIMARY KEY, user_id INTEGER, role_id INTEGER, scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER)');
    $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
    $db->exec('CREATE TABLE folders (id INTEGER PRIMARY KEY, fiscal_year INTEGER, created_by INTEGER)');
    $db->exec('INSERT INTO roles VALUES (1, 1)');
    $db->prepare('INSERT INTO permissions VALUES (1, ?)')->execute([$permission]);
    $db->exec('INSERT INTO role_permissions VALUES (1, 1)');
    $db->prepare('INSERT INTO user_access_grants VALUES (1, 1, 1, ?, 1, 1)')->execute([$scope]);
    register_shutdown_function(static function (): void { echo "\nSTATUS=" . http_response_code(); });
    $controller = new \App\Api\Controllers\VaultFolderController();
    if ($action === 'years') {
        $controller->years();
    } else {
        $controller->delete('999');
    }
}
