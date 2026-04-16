<?php
$conn = new mysqli('localhost', 'root', '', '');
if ($conn->connect_error) die('Connection failed: ' . $conn->connect_error);

$sql = "CREATE DATABASE IF NOT EXISTS inventrix_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
$conn->query($sql);
$conn->select_db('inventrix_db');

$tables = [
"CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','manager','staff') DEFAULT 'staff',
    avatar VARCHAR(10) DEFAULT '📦',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)",
"CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    color VARCHAR(20) DEFAULT '#6366f1',
    icon VARCHAR(10) DEFAULT '📁',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)",
"CREATE TABLE IF NOT EXISTS items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    sku VARCHAR(100) UNIQUE NOT NULL,
    category_id INT,
    description TEXT,
    quantity INT DEFAULT 0,
    min_stock INT DEFAULT 10,
    price DECIMAL(10,2) DEFAULT 0.00,
    cost DECIMAL(10,2) DEFAULT 0.00,
    unit VARCHAR(50) DEFAULT 'pcs',
    location VARCHAR(100),
    supplier VARCHAR(200),
    image_url VARCHAR(500),
    status ENUM('active','inactive','discontinued') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
)",
"CREATE TABLE IF NOT EXISTS stock_movements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    user_id INT,
    type ENUM('in','out','adjustment','transfer') NOT NULL,
    quantity INT NOT NULL,
    quantity_before INT NOT NULL,
    quantity_after INT NOT NULL,
    reference VARCHAR(200),
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
)",
"CREATE TABLE IF NOT EXISTS settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    setting_group VARCHAR(50) DEFAULT 'general'
)"
];

foreach ($tables as $sql) {
    if (!$conn->query($sql)) echo "Error: " . $conn->error . "\n";
}

// Default settings
$defaultSettings = [
    ['company_name', 'INVENTRIX', 'general'],
    ['currency', 'XAF', 'general'],
    ['currency_symbol', 'FCFA', 'general'],
    ['low_stock_alert', '10', 'alerts'],
    ['timezone', 'Africa/Douala', 'general'],
    ['items_per_page', '20', 'display'],
    ['theme', 'dark', 'display'],
];
foreach ($defaultSettings as $s) {
    $conn->query("INSERT IGNORE INTO settings (setting_key, setting_value, setting_group) VALUES ('{$s[0]}','{$s[1]}','{$s[2]}')");
}

// Default categories
$cats = [
    ['Electronics', '#6366f1', '⚡'],
    ['Office Supplies', '#10b981', '📎'],
    ['Raw Materials', '#f59e0b', '🧱'],
    ['Finished Goods', '#ef4444', '📦'],
    ['Tools & Equipment', '#8b5cf6', '🔧'],
    ['Consumables', '#06b6d4', '🧴'],
];
foreach ($cats as $c) {
    $name = $conn->real_escape_string($c[0]);
    $conn->query("INSERT IGNORE INTO categories (name, color, icon) VALUES ('$name', '$c[1]', '$c[2]')");
}

echo json_encode(['success' => true, 'message' => 'Database initialized successfully']);
$conn->close();
?>
