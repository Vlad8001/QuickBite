<?php
// Спільні функції для всіх API-скриптів.
require_once __DIR__ . '/../config/db.php';

session_start();
header('Content-Type: application/json; charset=utf-8');

function json_response($data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $message, int $code = 400): void
{
    json_response(['error' => $message], $code);
}

// Тіло запиту (JSON) як масив
function input(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

// Безпечне читання GET-параметра: масив (?x[]=1) → 400, а не внутрішня помилка
function get_param(string $name, string $default = ''): string
{
    if (!isset($_GET[$name])) return $default;
    if (!is_string($_GET[$name])) json_error("Параметр «{$name}» має бути рядком");
    return $_GET[$name];
}

// Поточний працівник або 401; якщо задано ролі — перевірка прав (403)
function require_staff(array $roles = []): array
{
    if (empty($_SESSION['staff'])) json_error('Необхідна авторизація', 401);
    $staff = $_SESSION['staff'];
    if ($roles && !in_array($staff['role'], $roles, true)) json_error('Недостатньо прав', 403);
    return $staff;
}

// Значення налаштування закладу
function setting(string $name, string $default = ''): string
{
    $st = db()->prepare('SELECT value FROM settings WHERE name = ?');
    $st->execute([$name]);
    $v = $st->fetchColumn();
    return $v === false ? $default : $v;
}

set_exception_handler(function (Throwable $e) {
    error_log($e->getMessage());
    json_error('Внутрішня помилка сервера', 500);
});
