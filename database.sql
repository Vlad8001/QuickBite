-- =====================================================================
-- QuickBite — веб-орієнтована система закладу швидкого харчування
-- Схема бази даних (MySQL 8 / MariaDB 10.5+)
-- =====================================================================
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS quickbite
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE quickbite;

-- Персонал закладу: адміністратор керує всім, кухар — лише замовленнями
CREATE TABLE IF NOT EXISTS staff (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','cook') NOT NULL DEFAULT 'cook',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Категорії меню (бургери, напої …)
CREATE TABLE IF NOT EXISTS categories (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(60) NOT NULL UNIQUE,
  icon       VARCHAR(8)  NOT NULL DEFAULT '🍽',
  sort_order INT         NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- Позиції меню
CREATE TABLE IF NOT EXISTS menu_items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id  INT UNSIGNED NOT NULL,
  name         VARCHAR(100) NOT NULL,
  description  VARCHAR(255) NULL,
  price        DECIMAL(8,2) NOT NULL,
  prep_minutes TINYINT UNSIGNED NOT NULL DEFAULT 5,   -- норматив часу приготування, хв
  icon         VARCHAR(8)   NOT NULL DEFAULT '🍔',
  is_available TINYINT(1)   NOT NULL DEFAULT 1,       -- є в наявності (стоп-лист = 0)
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_items_category FOREIGN KEY (category_id)
    REFERENCES categories(id) ON DELETE RESTRICT,
  CONSTRAINT chk_items_price CHECK (price > 0),
  INDEX idx_items_category (category_id, is_available)
) ENGINE=InnoDB;

-- Замовлення клієнтів (без реєстрації: доступ до статусу — за секретним токеном)
CREATE TABLE IF NOT EXISTS orders (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number         SMALLINT UNSIGNED NOT NULL,            -- номер на табло, з 1 щодня
  token          CHAR(32)     NOT NULL UNIQUE,          -- для сторінки відстеження
  customer_name  VARCHAR(60)  NOT NULL,
  phone          VARCHAR(20)  NOT NULL,
  order_type     ENUM('dine_in','takeaway') NOT NULL DEFAULT 'takeaway',
  comment        VARCHAR(255) NULL,
  status         ENUM('new','cooking','ready','completed','cancelled') NOT NULL DEFAULT 'new',
  total          DECIMAL(10,2) NOT NULL,
  prep_minutes   DECIMAL(5,1) NOT NULL,                 -- власний час приготування T_own, хв
  estimated_minutes SMALLINT UNSIGNED NOT NULL,         -- прогноз часу готовності T, хв
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cooking_at     DATETIME NULL,                         -- початок приготування
  ready_at       DATETIME NULL,                         -- фактичний момент готовності
  completed_at   DATETIME NULL,
  INDEX idx_orders_status (status, created_at),
  INDEX idx_orders_created (created_at)
) ENGINE=InnoDB;

-- Склад замовлення («багато-до-багатьох» між orders і menu_items)
CREATE TABLE IF NOT EXISTS order_items (
  order_id     INT UNSIGNED NOT NULL,
  menu_item_id INT UNSIGNED NOT NULL,
  quantity     TINYINT UNSIGNED NOT NULL,
  unit_price   DECIMAL(8,2) NOT NULL,   -- ціна на момент замовлення (меню може змінитися)
  PRIMARY KEY (order_id, menu_item_id),
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_item  FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE RESTRICT,
  CONSTRAINT chk_oi_qty CHECK (quantity BETWEEN 1 AND 20)
) ENGINE=InnoDB;

-- Налаштування закладу (ключ — значення)
CREATE TABLE IF NOT EXISTS settings (
  name  VARCHAR(40) PRIMARY KEY,
  value VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO settings (name, value) VALUES
  ('cooks_count', '2'),        -- кількість кухарів на зміні
  ('extra_item_minutes', '0.5'); -- додатковий час на кожну додаткову одиницю, хв
