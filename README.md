# QuickBite — веб-орієнтована система закладу швидкого харчування

Курсова робота з дисципліни «Веб-технології та веб-дизайн».

**Стек:** PHP 8 (без фреймворків) · MySQL 8 / MariaDB 10 · HTML5 · CSS3 · JavaScript (Fetch API) · REST API · JSON

## Можливості
**Для клієнта (без реєстрації)**
- меню за категоріями, кошик, оформлення замовлення «з собою» або «у закладі»;
- прогноз часу готовності з урахуванням черги кухні;
- сторінка відстеження замовлення за секретним посиланням (автооновлення);
- табло видачі для екрана в залі (лише номери замовлень).

**Для персоналу**
- вхід за ролями: адміністратор і кухар;
- кухня: замовлення в колонках «Нові / Готуються / Готові», зміна статусів, контроль запізнень;
- історія замовлень за день;
- меню: позиції, ціни, нормативи приготування, стоп-лист, категорії;
- статистика: виручка, середній чек, пікові години, ABC-аналіз, точність прогнозу (MAE);
- звіт для друку / PDF і експорт у CSV; налаштування моделі (кількість кухарів).

## Математичні моделі (`api/model.php`)
- Прогноз часу готовності: `T = ⌈ Σr_k / N + max(t_i) + δ·(Q − 1) ⌉`
- ABC-аналіз продажів за накопиченою часткою виручки (80 % / 95 %).

## Встановлення (XAMPP, Windows)
1. Встановіть XAMPP, запустіть **Apache** і **MySQL**.
2. Скопіюйте папку `quickbite` у `C:\xampp\htdocs\`.
3. http://localhost/phpmyadmin → **Імпорт** → `database.sql`, потім `demo_data.sql`.
4. Відкрийте http://localhost/quickbite/ — меню для клієнтів.
5. Панель персоналу: http://localhost/quickbite/public/staff/login.html
   - адміністратор: `admin@quickbite.ua` / `admin123`
   - кухар: `cook@quickbite.ua` / `cook123`
6. Табло видачі: http://localhost/quickbite/public/board.html

Якщо пароль MySQL не порожній — змініть `config/config.php` (або змінні середовища `QB_DB_*`).

## Структура
```
quickbite/
├── index.php              — перенаправлення на меню
├── database.sql           — схема БД (6 таблиць)
├── demo_data.sql          — демо-дані: меню, персонал, ~330 замовлень за 14 днів
├── config/                — налаштування та PDO-підключення
├── api/                   — REST API
│   ├── helpers.php        — JSON, сесії, ролі, get_param, налаштування
│   ├── model.php          — математичні моделі
│   ├── auth.php           — вхід персоналу
│   ├── menu.php           — меню (публічне + керування)
│   ├── categories.php     — категорії
│   ├── orders.php         — замовлення, відстеження, табло, статуси
│   ├── stats.php          — статистика і ABC-аналіз
│   ├── settings.php       — налаштування моделі
│   └── export.php         — CSV
├── public/
│   ├── index.html         — меню і кошик (клієнт)
│   ├── track.html         — відстеження замовлення
│   ├── board.html         — табло видачі
│   ├── staff/             — login.html, admin.html, report.html
│   ├── css/style.css
│   └── js/                — api.js, menu.js, admin.js
└── tests/
    ├── api_tests.sh       — 68 функціональних тестів API (curl)
    └── model_test.php     — 16 модульних тестів моделей
```

## Тести
```bash
mysql -uroot < demo_data.sql     # тести розраховані на демо-дані
php tests/model_test.php
bash tests/api_tests.sh http://localhost/quickbite
```

## API (коротко)
| Метод | URL | Доступ | Опис |
|---|---|---|---|
| POST/GET | `api/auth.php?action=login\|logout\|me` | персонал | вхід, вихід, поточний працівник |
| GET | `api/menu.php` | усі | меню (доступні позиції) |
| GET/POST/PUT/DELETE | `api/menu.php?all=1`, `api/menu.php?id=N` | адмін | керування меню |
| GET/POST/PUT/DELETE | `api/categories.php` | усі / адмін | категорії |
| POST | `api/orders.php` | усі | оформити замовлення |
| GET | `api/orders.php?token=…` | клієнт | статус свого замовлення |
| GET | `api/orders.php?board=1` | усі | табло видачі |
| GET | `api/orders.php`, `?date=РРРР-ММ-ДД` | персонал | активні / за день |
| PUT | `api/orders.php?id=N` | персонал | зміна статусу (скасування — адмін) |
| GET | `api/stats.php?days=14` | адмін | статистика |
| GET/PUT | `api/settings.php` | адмін | налаштування моделі |
| GET | `api/export.php?days=14` | адмін | CSV |
