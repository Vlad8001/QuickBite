<?php
// Автентифікація персоналу.
// POST api/auth.php?action=login   {email, password}
// POST api/auth.php?action=logout
// GET  api/auth.php?action=me
require_once __DIR__ . '/helpers.php';

switch (get_param('action')) {

    case 'login':
        $d     = input();
        $email = strtolower(trim((string)($d['email'] ?? '')));
        $pass  = (string)($d['password'] ?? '');

        $st = db()->prepare('SELECT id, name, email, role, password_hash FROM staff WHERE email = ?');
        $st->execute([$email]);
        $staff = $st->fetch();
        if (!$staff || !password_verify($pass, $staff['password_hash'])) {
            json_error('Невірний email або пароль', 401);
        }
        unset($staff['password_hash']);
        session_regenerate_id(true);          // захист від фіксації сесії
        $_SESSION['staff'] = $staff;
        json_response($staff);

    case 'logout':
        $_SESSION = [];
        session_destroy();
        json_response(['ok' => true]);

    case 'me':
        json_response(require_staff());

    default:
        json_error('Невідома дія', 404);
}
