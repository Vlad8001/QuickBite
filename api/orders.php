<?php
// Замовлення.
// POST api/orders.php                 — (клієнт) оформити замовлення
//        {customer_name, phone, order_type: dine_in|takeaway, comment?, items: [{id, qty}]}
// GET  api/orders.php?token=…         — (клієнт) статус свого замовлення
// GET  api/orders.php?board=1         — (табло) номери замовлень, що готуються і готові
// GET  api/orders.php                 — (персонал) активні замовлення: нові, готуються, готові
// GET  api/orders.php?date=РРРР-ММ-ДД — (персонал) усі замовлення за день
// PUT  api/orders.php?id=N {status}   — (персонал) змінити статус:
//        new → cooking → ready → completed; скасування (cancelled) — лише адміністратор
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/model.php';

const ORDER_TYPES = ['dine_in', 'takeaway'];
// Дозволені переходи між статусами (кінцевий автомат замовлення)
const TRANSITIONS = [
    'new'       => ['cooking', 'cancelled'],
    'cooking'   => ['ready', 'cancelled'],
    'ready'     => ['completed'],
    'completed' => [],
    'cancelled' => [],
];

$method = $_SERVER['REQUEST_METHOD'];

// Склад замовлень одним запитом для всіх (без «N+1»)
function attach_items(array &$orders): void
{
    if (!$orders) return;
    $ids = array_map(fn($o) => (int)$o['id'], $orders);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT oi.order_id, oi.quantity, oi.unit_price, m.name, m.icon
                           FROM order_items oi JOIN menu_items m ON m.id = oi.menu_item_id
                          WHERE oi.order_id IN ($ph) ORDER BY m.name");
    $st->execute($ids);
    $by = [];
    foreach ($st->fetchAll() as $r) {
        $by[$r['order_id']][] = ['name' => $r['name'], 'icon' => $r['icon'],
            'quantity' => (int)$r['quantity'], 'unit_price' => (float)$r['unit_price']];
    }
    foreach ($orders as &$o) {
        $o['items'] = $by[$o['id']] ?? [];
        $o['total'] = (float)$o['total'];
    }
    unset($o);
}

// Сума залишків часу всіх активних замовлень (для T_q)
function active_remaining(?int $exceptId = null): array
{
    $st = db()->query("SELECT id, status, prep_minutes,
                              TIMESTAMPDIFF(SECOND, cooking_at, NOW()) / 60 AS since_cooking
                         FROM orders WHERE status IN ('new','cooking')");
    $rem = [];
    foreach ($st->fetchAll() as $o) {
        if ($exceptId && (int)$o['id'] === $exceptId) continue;
        $rem[] = remaining_minutes($o['status'], (float)$o['prep_minutes'],
                                   $o['since_cooking'] === null ? null : (float)$o['since_cooking']);
    }
    return $rem;
}

switch ($method) {

    // ---------- Оформлення замовлення клієнтом ----------
    case 'POST':
        $d = input();
        $name  = trim((string)($d['customer_name'] ?? ''));
        $phone = trim((string)($d['phone'] ?? ''));
        $type  = (string)($d['order_type'] ?? 'takeaway');
        $comment = trim((string)($d['comment'] ?? ''));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) json_error('Вкажіть імʼя (2–60 символів)');
        if (!preg_match('/^\+?[0-9][0-9 ()\-]{8,18}$/', $phone)) json_error('Некоректний номер телефону');
        if (!in_array($type, ORDER_TYPES, true)) json_error('Некоректний тип замовлення');
        if (mb_strlen($comment) > 255) json_error('Коментар — до 255 символів');

        $items = $d['items'] ?? null;
        if (!is_array($items) || !$items) json_error('Кошик порожній');
        if (count($items) > 15) json_error('Забагато різних позицій (до 15)');

        // Збираємо кількості за id (повтори однієї позиції додаються)
        $qty = [];
        foreach ($items as $it) {
            $iid = filter_var($it['id'] ?? null, FILTER_VALIDATE_INT);
            $q   = filter_var($it['qty'] ?? null, FILTER_VALIDATE_INT);
            if ($iid === false || $q === false || $q < 1) json_error('Некоректна позиція в кошику');
            $qty[$iid] = ($qty[$iid] ?? 0) + $q;
            if ($qty[$iid] > 20) json_error('Не більше 20 одиниць однієї позиції');
        }

        // Ціни і нормативи беремо ТІЛЬКИ з БД — клієнтським цінам не довіряємо
        $ph = implode(',', array_fill(0, count($qty), '?'));
        $st = db()->prepare("SELECT id, name, price, prep_minutes, is_available FROM menu_items WHERE id IN ($ph)");
        $st->execute(array_keys($qty));
        $menu = [];
        foreach ($st->fetchAll() as $m) $menu[(int)$m['id']] = $m;

        $total = 0.0; $forModel = [];
        foreach ($qty as $iid => $q) {
            if (!isset($menu[$iid])) json_error('Позицію не знайдено', 404);
            if (!$menu[$iid]['is_available']) json_error("«{$menu[$iid]['name']}» зараз недоступна", 409);
            $total += (float)$menu[$iid]['price'] * $q;
            $forModel[] = ['prep' => (int)$menu[$iid]['prep_minutes'], 'qty' => $q];
        }

        // Модель прогнозу часу готовності
        $own   = own_prep_minutes($forModel, (float)setting('extra_item_minutes', '0.5'));
        $queue = queue_minutes(active_remaining(), (int)setting('cooks_count', '2'));
        $est   = estimate_minutes($queue, $own);

        $pdo = db();
        $pdo->beginTransaction();
        try {
            // Номер на табло: наступний за сьогодні (блокуємо рядки дня, щоб номери не повторились)
            $number = (int)$pdo->query("SELECT COALESCE(MAX(number), 0) + 1 FROM orders
                                         WHERE created_at >= CURDATE() FOR UPDATE")->fetchColumn();
            $token = bin2hex(random_bytes(16));
            $st = $pdo->prepare('INSERT INTO orders (number, token, customer_name, phone, order_type, comment,
                                   total, prep_minutes, estimated_minutes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $st->execute([$number, $token, $name, $phone, $type, $comment ?: null, round($total, 2), $own, $est]);
            $orderId = (int)$pdo->lastInsertId();

            $ins = $pdo->prepare('INSERT INTO order_items (order_id, menu_item_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
            foreach ($qty as $iid => $q) $ins->execute([$orderId, $iid, $q, $menu[$iid]['price']]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        json_response(['number' => $number, 'token' => $token, 'total' => round($total, 2),
                       'estimated_minutes' => $est, 'prep_minutes' => $own, 'queue_minutes' => round($queue, 1)], 201);

    case 'GET':
        // ---------- Статус замовлення для клієнта ----------
        $token = get_param('token');
        if ($token !== '') {
            if (!preg_match('/^[0-9a-f]{32}$/', $token)) json_error('Замовлення не знайдено', 404);
            $st = db()->prepare('SELECT id, number, customer_name, order_type, status, total, estimated_minutes,
                                        created_at, ready_at,
                                        DATE_ADD(created_at, INTERVAL estimated_minutes MINUTE) AS eta
                                   FROM orders WHERE token = ?');
            $st->execute([$token]);
            $o = $st->fetch();
            if (!$o) json_error('Замовлення не знайдено', 404);
            // Скільки замовлень у черзі перед цим
            $st = db()->prepare("SELECT COUNT(*) FROM orders WHERE status IN ('new','cooking') AND id < ?");
            $st->execute([$o['id']]);
            $o['ahead'] = in_array($o['status'], ['new', 'cooking'], true) ? (int)$st->fetchColumn() : 0;
            $list = [$o];
            attach_items($list);
            unset($list[0]['id']);
            json_response($list[0]);
        }

        // ---------- Табло видачі (публічне, лише номери) ----------
        if (get_param('board') === '1') {
            $rows = db()->query("SELECT number, status FROM orders
                                  WHERE created_at >= CURDATE() AND status IN ('new','cooking','ready')
                                  ORDER BY number")->fetchAll();
            json_response([
                'cooking' => array_values(array_map(fn($r) => (int)$r['number'], array_filter($rows, fn($r) => $r['status'] !== 'ready'))),
                'ready'   => array_values(array_map(fn($r) => (int)$r['number'], array_filter($rows, fn($r) => $r['status'] === 'ready'))),
            ]);
        }

        // ---------- Список для персоналу ----------
        require_staff();
        $date = get_param('date');
        if ($date !== '') {
            $dt = DateTime::createFromFormat('!Y-m-d', $date);
            if (!$dt || $dt->format('Y-m-d') !== $date) json_error('Некоректна дата (РРРР-ММ-ДД)');
            $st = db()->prepare('SELECT * FROM orders WHERE created_at >= ? AND created_at < ? + INTERVAL 1 DAY ORDER BY id DESC');
            $st->execute([$date, $date]);
        } else {
            $st = db()->query("SELECT * FROM orders WHERE status IN ('new','cooking','ready') ORDER BY id");
        }
        $orders = $st->fetchAll();
        foreach ($orders as &$o) unset($o['token']);   // токен клієнта персоналу не потрібен
        unset($o);
        attach_items($orders);
        json_response($orders);

    // ---------- Зміна статусу персоналом ----------
    case 'PUT':
        $staff = require_staff();
        $id = (int)get_param('id', '0');
        $new = (string)(input()['status'] ?? '');

        $st = db()->prepare('SELECT id, status FROM orders WHERE id = ?');
        $st->execute([$id]);
        $o = $st->fetch();
        if (!$o) json_error('Замовлення не знайдено', 404);
        if (!in_array($new, TRANSITIONS[$o['status']] ?? [], true)) {
            json_error("Неможливо змінити статус «{$o['status']}» на «{$new}»", 409);
        }
        if ($new === 'cancelled' && $staff['role'] !== 'admin') json_error('Скасувати замовлення може лише адміністратор', 403);

        $stamp = ['cooking' => 'cooking_at', 'ready' => 'ready_at', 'completed' => 'completed_at'][$new] ?? null;
        $sql = 'UPDATE orders SET status = ?' . ($stamp ? ", $stamp = NOW()" : '') . ' WHERE id = ? AND status = ?';
        $st = db()->prepare($sql);
        $st->execute([$new, $id, $o['status']]);   // умова на старий статус — захист від одночасних змін
        if ($st->rowCount() === 0) json_error('Статус уже змінено іншим працівником', 409);
        json_response(['id' => $id, 'status' => $new]);

    default:
        json_error('Метод не підтримується', 405);
}
