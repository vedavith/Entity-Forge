<?php

namespace EntityForge\Database;

use PDO;
use PDOException;

class Connection
{
    private PDO $pdo;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        try {
            $dsn = sprintf(
                '%s:host=%s;port=%s;dbname=%s',
                $config['driver'],
                $config['host'],
                $config['port'],
                $config['database']
            );

            $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];

            if ($config['driver'] === 'mysql') {
                // Don't inherit the server/client default (often latin1 or 3-byte utf8)
                $dsn .= ';charset=' . ($config['charset'] ?? 'utf8mb4');

                // rowCount() must report matched rows, not changed rows, or an
                // UPDATE that writes identical values looks like "not found".
                // Looked up by name: Pdo\Mysql only exists on 8.4+, and the
                // PDO::MYSQL_* form is deprecated on 8.5.
                $foundRows = (int) constant(PHP_VERSION_ID >= 80400
                    ? 'Pdo\Mysql::ATTR_FOUND_ROWS'
                    : 'PDO::MYSQL_ATTR_FOUND_ROWS');
                $options[$foundRows] = true;
            }

            $this->pdo = new PDO(
                $dsn,
                $config['username'],
                $config['password'],
                $options
            );
        } catch (PDOException $e) {
            throw new \Exception("DB Connection failed: " . $e->getMessage(), 0, $e);
        }
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }
}