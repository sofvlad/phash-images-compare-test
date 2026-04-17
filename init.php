<?php

function initDb(): SQLite3
{
    $db = new SQLite3(__DIR__ . '/database.db');

    $db->exec("PRAGMA foreign_keys = ON;");

    $db->exec("
        CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE
        )
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS images (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            path TEXT,
            phash_prefix TEXT,
            phash TEXT,
            category_id INTEGER,
            created_at TEXT,
            FOREIGN KEY (category_id) REFERENCES categories(id)
        )
    ");

    $db->exec("CREATE INDEX IF NOT EXISTS idx_images_phash_prefix ON images(phash_prefix)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_images_created_at ON images(created_at)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_images_category_id ON images(category_id)");

    $db->exec("INSERT OR IGNORE INTO categories (name) VALUES ('Forest')");
    $db->exec("INSERT OR IGNORE INTO categories (name) VALUES ('Office')");

    $db->exec('DELETE FROM images');
    $db->exec('DELETE FROM categories');
    $db->exec("DELETE FROM sqlite_sequence WHERE name='images'");
    $db->exec("DELETE FROM sqlite_sequence WHERE name='categories'");

    return $db;
}
