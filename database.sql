CREATE DATABASE IF NOT EXISTS intake CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE intake;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    email VARCHAR(254) NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    lang ENUM('es','en') NOT NULL DEFAULT 'es'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS daily_goals (
    user_id INT UNSIGNED PRIMARY KEY,
    kcal INT UNSIGNED NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS meals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    kind ENUM('breakfast','lunch','dinner','snack') NOT NULL,
    day DATE NOT NULL,
    INDEX (user_id, day),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS meal_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    meal_id INT UNSIGNED NOT NULL,
    food VARCHAR(160) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    unit ENUM('g','ml','unit') NOT NULL,
    kcal DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (meal_id) REFERENCES meals(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS templates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    kind ENUM('breakfast','lunch','dinner','snack') NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS template_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    template_id INT UNSIGNED NOT NULL,
    food VARCHAR(160) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    unit ENUM('g','ml','unit') NOT NULL,
    kcal DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (username, email, name, password_hash, role, lang)
SELECT 'admin', 'admin@intake.local', 'Admin', '$2y$12$VS.r3gS8sEYI5XeYHm9QsueXJC6vLwUt8k5pURRKGbNOlP7YrgsH2', 'admin', 'es'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'admin');
