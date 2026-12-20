import random, subprocess, math
random.seed(46)
def h(p): return subprocess.run(['php','-r',f'echo password_hash("{p}", PASSWORD_DEFAULT);'],capture_output=True,text=True).stdout
cats=[(1,'Бургери','🍔',1),(2,'Хот-доги і рол','🌭',2),(3,'Картопля і снеки','🍟',3),(4,'Салати','🥗',4),(5,'Напої','🥤',5),(6,'Десерти','🍦',6)]
items=[ # id,cat,name,desc,price,prep,icon,weight
(1,1,'Чізбургер','Яловича котлета, чедер, соус барбекю',109,6,'🍔',14),
(2,1,'Бургер «Класик»','Котлета, томат, салат, цибуля, фірмовий соус',129,7,'🍔',12),
(3,1,'Подвійний смеш','Дві котлети, подвійний чедер, бекон',189,9,'🍔',8),
(4,1,'Курячий бургер','Філе в паніровці, капуста коул-слоу',119,7,'🍔',7),
(5,1,'Веган-бургер','Нутова котлета, авокадо, свіжі овочі',139,8,'🌱',3),
(6,2,'Хот-дог класичний','Баварська сосиска, гірчиця, кетчуп',79,4,'🌭',7),
(7,2,'Хот-дог з беконом','Сосиска, бекон, карамелізована цибуля',99,5,'🌭',4),
(8,2,'Курячий рол','Тортилья, курка гриль, овочі, часниковий соус',119,6,'🌯',6),
(9,3,'Картопля фрі','Порція 150 г',59,4,'🍟',16),
(10,3,'Картопля по-селянськи','Часточки зі спеціями',65,5,'🥔',6),
(11,3,'Нагетси 6 шт.','Куряче філе в хрусткій паніровці',89,5,'🍗',8),
(12,3,'Цибулеві кільця','8 шт., соус на вибір',69,4,'🧅',3),
(13,4,'Салат «Цезар» з куркою','Ромен, курка, пармезан, крутони',125,6,'🥗',3),
(14,5,'Кола 0,5 л','',45,1,'🥤',15),
(15,5,'Лимонад домашній','Лимон, м’ята, 0,4 л',55,2,'🍋',6),
(16,5,'Кава американо','',49,2,'☕',5),
(17,5,'Молочний коктейль','Ваніль або полуниця, 0,4 л',75,3,'🥛',5),
(18,6,'Морозиво з топінгом','Пломбір, карамель або шоколад',59,2,'🍦',5),
(19,6,'Чізкейк','Класичний нью-йорк',89,2,'🍰',3),
(20,6,'Пончик','Глазурований',39,1,'🍩',2),
]
L=[]
L.append('-- Демонстраційні дані QuickBite (УВАГА: очищає таблиці замовлень, меню і персоналу)')
L.append('-- Вхід персоналу: admin@quickbite.ua / admin123 (адміністратор), cook@quickbite.ua / cook123 (кухар)')
L.append('-- Дати задаються відносно поточного моменту, тож статистика завжди «свіжа».')
L.append('SET NAMES utf8mb4;\nUSE quickbite;\nSET FOREIGN_KEY_CHECKS = 0;')
for t in ['order_items','orders','menu_items','categories','staff']: L.append(f'TRUNCATE TABLE {t};')
L.append('SET FOREIGN_KEY_CHECKS = 1;')
L.append(f"INSERT INTO staff (name, email, password_hash, role) VALUES ('Олена Адміненко', 'admin@quickbite.ua', '{h('admin123')}', 'admin'), ('Андрій Кухаренко', 'cook@quickbite.ua', '{h('cook123')}', 'cook');")
L.append('INSERT INTO categories (id, name, icon, sort_order) VALUES ' + ', '.join(f"({c[0]}, '{c[1]}', '{c[2]}', {c[3]})" for c in cats) + ';')
def q(s): return "'" + s.replace("'","''") + "'"
L.append('INSERT INTO menu_items (id, category_id, name, description, price, prep_minutes, icon, is_available) VALUES\n' + ',\n'.join(
  f"({i[0]}, {i[1]}, {q(i[2])}, {q(i[3]) if i[3] else 'NULL'}, {i[4]}, {i[5]}, '{i[6]}', {0 if i[0]==12 else 1})" for i in items) + ';')
L.append("REPLACE INTO settings (name, value) VALUES ('cooks_count', '2'), ('extra_item_minutes', '0.5');")
ids=[i[0] for i in items]; w=[i[7] for i in items]; by={i[0]:i for i in items}
def basket():
    n=random.choices([1,2,3,4,5],[20,35,25,13,7])[0]
    b={}
    for _ in range(n):
        it=random.choices(ids,w)[0]; b[it]=b.get(it,0)+random.choices([1,2,3],[80,16,4])[0]
    return b
def minute_of_day():
    # піки в обід і ввечері
    hh=random.choices(range(10,22),[3,5,10,12,7,5,4,6,10,11,7,4])[0]
    return hh*60+random.randint(0,59)
orders=[]; oid=0
for d in range(13,-1,-1):
    cnt=random.randint(18,34) if d>0 else 14
    times=sorted(minute_of_day() for _ in range(cnt)) if d>0 else sorted(random.sample(range(25,420),cnt-6),reverse=True)+[14,11,8,6,4,2]
    for k,t in enumerate(times,1):
        oid+=1; b=basket()
        units=sum(b.values()); own=max(by[i][5] for i in b)+0.5*(units-1)
        queue=random.choice([0,0,1.5,2,3,4,5,6.5,8])
        est=math.ceil(own+queue)
        total=sum(by[i][4]*qq for i,qq in b.items())
        if d>0: created=f"CURDATE() - INTERVAL {d} DAY + INTERVAL {t} MINUTE"; base_status='completed'
        else: created=f"NOW() - INTERVAL {t} MINUTE"
        if d==0:
            st = 'completed' if t>=25 else {14:'ready',11:'ready',8:'cooking',6:'cooking',4:'new',2:'new'}[t]
        else:
            st='cancelled' if random.random()<0.03 else 'completed'
        actual=max(2, est+random.choice([-3,-2,-1,-1,0,0,0,1,1,2,3,4]))
        if d==0 and st in ('new','cooking'): actual=None
        if d==0 and st=='ready': actual=min(actual, t-1)
        cook = None if st=='new' else random.choice([1,1,2])
        ready = None if actual is None or st=='cancelled' else actual
        compl = None if st!='completed' else (ready or 0)+random.randint(1,5)
        def at(m): return 'NULL' if m is None else f"{created} + INTERVAL {m} MINUTE"
        name=random.choice(['Олег','Марія','Ірина','Дмитро','Сергій','Анна','Тарас','Юлія','Максим','Софія','Віктор','Оксана','Назар','Катерина'])
        phone='+38067'+str(random.randint(1000000,9999999))
        typ=random.choices(['dine_in','takeaway'],[45,55])[0]
        tok=''.join(random.choice('0123456789abcdef') for _ in range(32))
        orders.append((oid,k,tok,name,phone,typ,st,total,own,est,created,at(cook),at(ready),at(compl),b))
rows=[]
for o in orders:
    rows.append(f"({o[0]}, {o[1]}, '{o[2]}', '{o[3]}', '{o[4]}', '{o[5]}', '{o[6]}', {o[7]}, {o[8]}, {o[9]}, {o[10]}, {o[11]}, {o[12]}, {o[13]})")
L.append('INSERT INTO orders (id, number, token, customer_name, phone, order_type, status, total, prep_minutes, estimated_minutes, created_at, cooking_at, ready_at, completed_at) VALUES\n' + ',\n'.join(rows) + ';')
oi=[]
for o in orders:
    for i,qq in o[14].items(): oi.append(f"({o[0]}, {i}, {qq}, {by[i][4]})")
L.append('INSERT INTO order_items (order_id, menu_item_id, quantity, unit_price) VALUES\n' + ',\n'.join(oi) + ';')
open('/home/claude/qb/quickbite/demo_data.sql','w').write('\n'.join(L)+'\n')
print(len(orders),'orders',len(oi),'lines')
