<?php
declare(strict_types=1);

/**
 * PDO SQLite veritabanı bağlantısı.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dbPath = __DIR__ . '/../database/muze_katalogu.sqlite';

    if (!file_exists($dbPath)) {
        http_response_code(500);
        exit('Veritabanı dosyası bulunamadı: database/muze_katalogu.sqlite');
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        if (method_exists(PDO::class, 'connect')) {
            $pdo = PDO::connect('sqlite:' . $dbPath, null, null, $options);
        } else {
            $pdo = new PDO('sqlite:' . $dbPath, null, null, $options);
        }
    } catch (PDOException $e) {
        http_response_code(500);
        exit('Veritabanı bağlantısı kurulamadı. Hata: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }

    // Yabancı anahtar (Foreign Key) kısıtlarını aktif et
    $pdo->exec('PRAGMA foreign_keys = ON;');

    // Türkçe büyük/küçük harf duyarlı olmayan arama için özel SQLite fonksiyonu
    $trLower = static function (?string $text): string {
        if ($text === null) {
            return '';
        }
        $text = str_replace(['I', 'İ', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], ['ı', 'i', 'ğ', 'ü', 'ş', 'ö', 'ç'], $text);
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($text, 'UTF-8');
        }
        return strtolower($text);
    };

    if (class_exists(\Pdo\Sqlite::class) && $pdo instanceof \Pdo\Sqlite) {
        $pdo->createFunction('tr_lower', $trLower, 1);
    } elseif (method_exists($pdo, 'sqliteCreateFunction')) {
        $pdo->sqliteCreateFunction('tr_lower', $trLower, 1);
    }

    return $pdo;
}