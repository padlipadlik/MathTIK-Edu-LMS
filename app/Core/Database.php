<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Database PDO Singleton
 *
 * Menjamin hanya ada satu koneksi PDO aktif per request dan selalu
 * menggunakan Native Prepared Statements untuk mencegah SQL Injection.
 */
final class Database
{
    private static ?Database $instance = null;
    private PDO $connection;

    /**
     * @param array<string, mixed> $config
     */
    private function __construct(array $config)
    {
        $driver   = $config['driver'] ?? 'mysql';
        $host     = $config['host'] ?? '127.0.0.1';
        $port     = (int) ($config['port'] ?? 3306);
        $dbname   = $config['database'] ?? '';
        $username = $config['username'] ?? 'root';
        $password = $config['password'] ?? '';
        $charset  = $config['charset'] ?? 'utf8mb4';

        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s;charset=%s',
            $driver,
            $host,
            $port,
            $dbname,
            $charset
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ];

        try {
            $this->connection = new PDO($dsn, $username, $password, $options);
        } catch (PDOException $e) {
            throw new RuntimeException('Koneksi database gagal: ' . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    /**
     * Mencegah duplikasi instance singleton.
     */
    private function __clone()
    {
    }

    /**
     * Mencegah unserialize pada singleton.
     */
    public function __wakeup(): void
    {
        throw new RuntimeException('Cannot unserialize Database singleton.');
    }

    /**
     * Mengambil instance tunggal Database.
     *
     * @param array<string, mixed>|null $config Opsional, otomatis membaca config/database.php jika null.
     */
    public static function getInstance(?array $config = null): self
    {
        if (self::$instance === null) {
            if ($config === null) {
                $configPath = dirname(__DIR__, 2) . '/config/database.php';
                if (!file_exists($configPath)) {
                    throw new RuntimeException('File config/database.php belum tersedia. Jalankan /install terlebih dahulu.');
                }
                $config = require $configPath;
            }
            self::$instance = new self($config);
        }

        return self::$instance;
    }

    /**
     * Reset instance (berguna saat unit testing atau setelah wizard /install selesai).
     */
    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    public function getConnection(): PDO
    {
        return $this->connection;
    }

    /**
     * Menjalankan prepared statement dengan parameter terikat.
     *
     * @param array<int|string, mixed> $params
     */
    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->connection->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Mengambil satu baris data atau null jika tidak ditemukan.
     *
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Mengambil seluruh baris data hasil query.
     *
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * Mengambil satu nilai kolom tunggal (mis. COUNT(*) atau SUM()).
     *
     * @param array<int|string, mixed> $params
     * @return mixed
     */
    public function fetchColumn(string $sql, array $params = [])
    {
        return $this->query($sql, $params)->fetchColumn();
    }

    /**
     * Menjalankan INSERT dan mengembalikan lastInsertId.
     *
     * @param array<int|string, mixed> $params
     */
    public function insert(string $sql, array $params = []): string
    {
        $this->query($sql, $params);
        return $this->connection->lastInsertId();
    }

    /**
     * Menjalankan UPDATE/DELETE dan mengembalikan jumlah baris terdampak.
     *
     * @param array<int|string, mixed> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    public function beginTransaction(): bool
    {
        return $this->connection->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->connection->commit();
    }

    public function rollBack(): bool
    {
        return $this->connection->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->connection->inTransaction();
    }

    /**
     * Menjalankan closure di dalam transaksi database secara aman.
     *
     * @return mixed
     * @throws Throwable
     */
    public function transaction(callable $callback)
    {
        $this->beginTransaction();
        try {
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->inTransaction()) {
                $this->rollBack();
            }
            throw $e;
        }
    }
}
