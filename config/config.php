<?php
// Налаштування підключення до бази даних.
// Для XAMPP за замовчуванням: користувач root, порожній пароль.
return [
    'db_host' => getenv('QB_DB_HOST') ?: '127.0.0.1',
    'db_name' => getenv('QB_DB_NAME') ?: 'quickbite',
    'db_user' => getenv('QB_DB_USER') ?: 'root',
    'db_pass' => getenv('QB_DB_PASS') !== false ? getenv('QB_DB_PASS') : '',
];
