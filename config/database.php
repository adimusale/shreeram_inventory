<?php
/**
 * ShreeRamSoft Inventory ERP
 * Database Configuration & Connection Provider (PDO Singleton)
 */

declare(strict_types=1);

class Database {
    private static ?PDO $instance = null;

    private const DB_HOST = '127.0.0.1';
    private const DB_PORT = '3306';
    private const DB_NAME = 'shreeram_inventory';
    private const DB_USER = 'root';
    private const DB_PASS = '';
    private const DB_CHARSET = 'utf8mb4';

    /**
     * Prevent direct instantiation
     */
    private function __construct() {}
    private function __clone() {}

    /**
     * Get single PDO connection instance
     */
    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                self::DB_HOST,
                self::DB_PORT,
                self::DB_NAME,
                self::DB_CHARSET
            );

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+05:30'"
            ];

            try {
                self::$instance = new PDO($dsn, self::DB_USER, self::DB_PASS, $options);
            } catch (PDOException $e) {
                error_log('Database Connection Error: ' . $e->getMessage());
                die('<h3>Database Connection Failed</h3><p>Could not connect to database <code>' . htmlspecialchars(self::DB_NAME) . '</code> on MySQL server. Please ensure XAMPP MySQL is running.</p>');
            }
        }

        return self::$instance;
    }
}

/**
 * Global helper function to get PDO instance
 */
function getDB(): PDO {
    return Database::getConnection();
}
