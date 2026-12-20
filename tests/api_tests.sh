#!/usr/bin/env bash
# Автоматизовані функціональні тести REST API QuickBite.
# Потрібні демо-дані (demo_data.sql). Запуск: bash tests/api_tests.sh http://localhost/quickbite
BASE="${1:-http://127.0.0.1:8081}/api"
ADM=$(mktemp); COOK=$(mktemp); ANON=$(mktemp)
PASS=0; FAIL=0

check() { # check <№> <назва> <очікуваний код> [<рядок, що має бути у відповіді>]
  if [[ "$CODE" == "$3" && ( -z "$4" || "$BODY" == *"$4"* ) ]]; then
    echo "PASS  $1  $2  (HTTP $CODE)"; PASS=$((PASS+1))
  else
    echo "FAIL  $1  $2  (очікувалось $3, отримано $CODE) ${BODY:0:200}"; FAIL=$((FAIL+1))
  fi
}
check_absent() { # check_absent <№> <назва> <рядок, якого НЕ має бути>
  if [[ "$CODE" == 200 && "$BODY" != *"$3"* ]]; then
    echo "PASS  $1  $2  (HTTP $CODE)"; PASS=$((PASS+1))
  else
    echo "FAIL  $1  $2  (HTTP $CODE) ${BODY:0:200}"; FAIL=$((FAIL+1))
  fi
}
check_true() { # check_true <№> <назва> <умова bash>
  if eval "$3"; then echo "PASS  $1  $2  (HTTP $CODE)"; PASS=$((PASS+1));
  else echo "FAIL  $1  $2  (умова: $3) ${BODY:0:200}"; FAIL=$((FAIL+1)); fi
}
# Тіло — через stdin: так кирилиця не псується в Git Bash на Windows
req() { # req <cookie> <метод> <шлях> [json]
  local out
  out=$(printf '%s' "$4" | curl -s -b "$1" -c "$1" -X "$2" -H 'Content-Type: application/json' \
        ${4:+--data-binary @-} -w $'\n%{http_code}' "$BASE/$3")
  CODE="${out##*$'\n'}"; BODY="${out%$'\n'*}"
}
jget() { printf '%s' "$BODY" | sed -E "s/.*\"$1\":\"?([^\",}]*)\"?.*/\1/"; }

# ===== Автентифікація і ролі =====
req $ANON GET "auth.php?action=me";                                           check T01 "Без входу — 401" 401
req $ANON POST "auth.php?action=login" '{"email":"admin@quickbite.ua","password":"wrong"}'; check T02 "Невірний пароль" 401
req $COOK POST "auth.php?action=login" '{"email":"cook@quickbite.ua","password":"cook123"}'; check T03 "Вхід кухаря" 200 '"role":"cook"'
req $ADM POST "auth.php?action=login" '{"email":"admin@quickbite.ua","password":"admin123"}'; check T04 "Вхід адміністратора" 200 '"role":"admin"'
check_absent T05 "Хеш пароля не повертається" "password_hash"

# ===== Меню =====
req $ANON GET "menu.php";                                                     check T06 "Публічне меню" 200 "Чізбургер"
check_absent T07 "Позиції зі стоп-листа не показуються клієнтам" "Цибулеві кільця"
req $ANON GET "menu.php?all=1";                                               check T08 "Повне меню без входу — 401" 401
req $COOK GET "menu.php?all=1";                                               check T09 "Повне меню кухарю — 403" 403
req $ADM GET "menu.php?all=1";                                                check T10 "Повне меню адміністратору (зі стоп-листом)" 200 "Цибулеві кільця"
req $COOK POST "menu.php" '{"name":"X","price":10,"prep_minutes":3,"category_id":1}'; check T11 "Кухар не може додати позицію" 403
req $ADM POST "menu.php" '{"name":"X","price":-5,"prep_minutes":3,"category_id":1}'; check T12 "Від’ємна ціна відхиляється" 400
req $ADM POST "menu.php" '{"name":"X","price":10,"prep_minutes":0,"category_id":1}'; check T13 "Норматив 0 хв відхиляється" 400
req $ADM POST "menu.php" '{"name":"X","price":10,"prep_minutes":3,"category_id":999}'; check T14 "Неіснуюча категорія" 404
req $ADM POST "menu.php" '{"name":"Тестовий бургер","price":150,"prep_minutes":8,"category_id":1,"icon":"🍔"}'
check T15 "Створення позиції" 201 '"price":150'
NEW_ITEM=$(jget id)
req $ADM PUT "menu.php?id=$NEW_ITEM" '{"price":155.5}';                       check T16 "Часткова зміна ціни" 200 '"price":155.5'
req $ADM PUT "menu.php?id=$NEW_ITEM" '{"is_available":false}'
req $ANON GET "menu.php";                                                     check_absent T17 "Позиція в стоп-листі зникає з меню" "Тестовий бургер"
req $ADM DELETE "menu.php?id=1";                                              check T18 "Замовлену позицію видалити не можна" 409
req $ADM DELETE "menu.php?id=$NEW_ITEM";                                      check T19 "Видалення незамовленої позиції" 200

# ===== Оформлення замовлення =====
OK_BODY='{"customer_name":"Тест","phone":"+380671234567","order_type":"takeaway","items":[{"id":3,"qty":1},{"id":9,"qty":2}]}'
req $ANON POST "orders.php" '{"customer_name":"Тест","phone":"+380671234567","items":[]}'; check T20 "Порожній кошик" 400
req $ANON POST "orders.php" '{"customer_name":"Тест","phone":"123","items":[{"id":1,"qty":1}]}'; check T21 "Некоректний телефон" 400
req $ANON POST "orders.php" '{"customer_name":"Т","phone":"+380671234567","items":[{"id":1,"qty":1}]}'; check T22 "Закоротке ім’я" 400
req $ANON POST "orders.php" '{"customer_name":"Тест","phone":"+380671234567","order_type":"delivery","items":[{"id":1,"qty":1}]}'; check T23 "Невідомий тип замовлення" 400
req $ANON POST "orders.php" '{"customer_name":"Тест","phone":"+380671234567","items":[{"id":12,"qty":1}]}'; check T24 "Позиція зі стоп-листа" 409
req $ANON POST "orders.php" '{"customer_name":"Тест","phone":"+380671234567","items":[{"id":9999,"qty":1}]}'; check T25 "Неіснуюча позиція" 404
req $ANON POST "orders.php" '{"customer_name":"Тест","phone":"+380671234567","items":[{"id":1,"qty":0}]}'; check T26 "Кількість 0" 400
req $ANON POST "orders.php" '{"customer_name":"Тест","phone":"+380671234567","items":[{"id":1,"qty":15},{"id":1,"qty":10}]}'; check T27 "Понад 20 одиниць однієї позиції (сумарно)" 400
req $ANON POST "orders.php" '{"customer_name":"Тест","phone":"+380671234567","items":[{"id":3,"qty":1,"price":1}],"total":1}'
check T28 "Ціна з клієнта ігнорується (сума з БД: 189)" 201 '"total":189'
req $ANON POST "orders.php" "$OK_BODY";                                       check T29 "Оформлення замовлення" 201 '"token":"'
TOKEN=$(jget token); NUM=$(jget number); EST=$(jget estimated_minutes); OWN=$(jget prep_minutes)
check_true T30 "Власний час: max(9, 4) + 0,5·(3 − 1) = 10" '[[ "$OWN" == "10" ]]'
check_true T31 "Прогноз не менший за власний час" '(( EST >= 10 ))'

# ===== Відстеження і табло =====
req $ANON GET "orders.php?token=$TOKEN";                                      check T32 "Статус за токеном" 200 '"status":"new"'
check_absent T33 "Клієнт не бачить телефон у відповіді" "380671234567"
req $ANON GET "orders.php?token=0123456789abcdef0123456789abcdef";            check T34 "Неіснуючий токен" 404
req $ANON GET "orders.php?token=%27%20OR%20%271%27%3D%271";                   check T35 "SQL-ін’єкція в токені" 404
req $ANON GET "orders.php?board=1";                                           check T36 "Табло містить номер" 200 "$NUM"
check_absent T37 "Табло без персональних даних" "Тест"

# ===== Кухня: зміна статусів =====
req $ANON GET "orders.php";                                                   check T38 "Список замовлень без входу — 401" 401
req $COOK GET "orders.php";                                                   check T39 "Кухар бачить активні замовлення" 200 "\"number\":$NUM"
check_absent T40 "Токени клієнтів не видаються персоналу" "$TOKEN"
OID=$(printf '%s' "$BODY" | grep -o "{\"id\":[0-9]*,\"number\":$NUM," | head -1 | grep -o '[0-9]*' | head -1)
req $COOK PUT "orders.php?id=$OID" '{"status":"ready"}';                      check T41 "Не можна перескочити «Готується»" 409
req $COOK PUT "orders.php?id=$OID" '{"status":"cancelled"}';                  check T42 "Кухар не може скасувати" 403
req $COOK PUT "orders.php?id=$OID" '{"status":"cooking"}';                    check T43 "Нове → Готується" 200
req $COOK PUT "orders.php?id=$OID" '{"status":"ready"}';                      check T44 "Готується → Готове" 200
req $ANON GET "orders.php?token=$TOKEN";                                      check T45 "Клієнт бачить «готове»" 200 '"status":"ready"'
req $ANON GET "orders.php?board=1";                                           check T46 "Номер у колонці «Готові»" 200 "\"ready\":["
check_true T47 "Номер саме серед готових" '[[ "$BODY" =~ \"ready\":\[[0-9,]*$NUM ]]'
req $COOK PUT "orders.php?id=$OID" '{"status":"completed"}';                  check T48 "Готове → Видано" 200
req $COOK PUT "orders.php?id=$OID" '{"status":"cooking"}';                    check T49 "Повернути видане неможливо" 409
req $COOK PUT "orders.php?id=999999" '{"status":"cooking"}';                  check T50 "Неіснуюче замовлення" 404

# ===== Модель: кількість кухарів впливає на прогноз =====
req $ADM PUT "settings.php" '{"cooks_count":0,"extra_item_minutes":0.5}';     check T51 "0 кухарів відхиляється" 400
req $COOK PUT "settings.php" '{"cooks_count":3,"extra_item_minutes":0.5}';    check T52 "Кухар не змінює налаштування" 403
req $ADM PUT "settings.php" '{"cooks_count":20,"extra_item_minutes":0.5}';    check T53 "Налаштування збережено" 200 '"cooks_count":20'
req $ANON POST "orders.php" "$OK_BODY"; EST20=$(jget estimated_minutes)
req $ADM PUT "settings.php" '{"cooks_count":1,"extra_item_minutes":0.5}'
req $ANON POST "orders.php" "$OK_BODY"; EST1=$(jget estimated_minutes)
check_true T54 "Один кухар → прогноз довший, ніж двадцять ($EST1 > $EST20)" '(( EST1 > EST20 ))'
req $ADM PUT "settings.php" '{"cooks_count":2,"extra_item_minutes":0.5}'

# ===== Звітність і статистика =====
req $COOK GET "stats.php";                                                    check T55 "Статистика кухарю — 403" 403
req $ADM GET "stats.php?days=14";                                             check T56 "Статистика адміністратору" 200 '"class":"A"'
check_true T57 "ABC: є позиції класу C" '[[ "$BODY" == *"\"class\":\"C\""* ]]'
req $ADM GET "stats.php?days=0";                                              check T58 "Період 0 днів відхиляється" 400
req $ADM GET "orders.php?date=$(date +%F)";                                   check T59 "Історія за сьогодні" 200 "\"number\":$NUM"
req $ADM GET "orders.php?date=2026-02-30";                                    check T60 "Неіснуюча дата" 400
req $ADM GET "orders.php?token%5B%5D=x";                                      check T61 "Параметр-масив → 400" 400
out=$(curl -s -b $ADM -D - -o /dev/null "$BASE/export.php?days=7"); CODE=200; BODY="$out"
check T62 "Експорт CSV" 200 "text/csv"

# ===== Категорії =====
req $ADM DELETE "categories.php?id=1";                                        check T63 "Непорожню категорію не видалити" 409
req $ADM POST "categories.php" '{"name":"Бургери"}';                          check T64 "Дубль категорії" 409
req $ADM POST "categories.php" '{"name":"Сезонне меню","icon":"🎃"}';         check T65 "Створення категорії" 201
CAT=$(jget id)
req $ADM DELETE "categories.php?id=$CAT";                                     check T66 "Видалення порожньої категорії" 200

# ===== Вихід =====
req $ADM POST "auth.php?action=logout";                                       check T67 "Вихід" 200
req $ADM GET "stats.php";                                                     check T68 "Після виходу — 401" 401

echo "-----"
echo "Пройдено: $PASS, не пройдено: $FAIL"
rm -f $ADM $COOK $ANON
[[ $FAIL -eq 0 ]]
