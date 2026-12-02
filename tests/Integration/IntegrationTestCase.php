<?php

namespace Tests\Integration;

use EntityForge\Tenant\TenantConnectionResolver;
use EntityForge\Tenant\TenantContext;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Runs against a real MySQL server. Each test gets its own throwaway database.
 *
 * Skipped unless EF_TEST_DB_HOST is set (CI sets it via the mysql service):
 *   EF_TEST_DB_HOST=127.0.0.1 EF_TEST_DB_USER=root EF_TEST_DB_PASSWORD=root vendor/bin/phpunit tests/Integration
 */
abstract class IntegrationTestCase extends TestCase
{
    protected PDO $root;
    protected string $dbName;

    protected function setUp(): void
    {
        $host = getenv('EF_TEST_DB_HOST');
        if ($host === false || $host === '') {
            $this->markTestSkipped('Set EF_TEST_DB_HOST (and EF_TEST_DB_USER / EF_TEST_DB_PASSWORD) to run MySQL integration tests.');
        }

        $this->dbName = 'ef_it_' . bin2hex(random_bytes(4));
        $this->root   = $this->connect(null);
        $this->root->exec("CREATE DATABASE `{$this->dbName}`");

        TenantContext::clear();
        TenantConnectionResolver::flush();
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        TenantConnectionResolver::flush();

        if (isset($this->root, $this->dbName)) {
            $this->root->exec("DROP DATABASE IF EXISTS `{$this->dbName}`");
        }
    }

    /** @return array<string, mixed> */
    protected function dbConfig(): array
    {
        return [
            'driver'   => 'mysql',
            'host'     => getenv('EF_TEST_DB_HOST'),
            'port'     => getenv('EF_TEST_DB_PORT') ?: 3306,
            'database' => $this->dbName,
            'username' => getenv('EF_TEST_DB_USER') ?: 'root',
            'password' => getenv('EF_TEST_DB_PASSWORD') ?: '',
        ];
    }

    /** @return array<string, mixed> */
    protected function config(string $strategy = 'shared'): array
    {
        return ['tenancy' => ['strategy' => $strategy], 'database' => $this->dbConfig()];
    }

    /** PDO on the test database (or on the server only, when $database is null). */
    protected function connect(?string $database = ''): PDO
    {
        $c   = $this->dbConfig();
        $db  = $database === '' ? $this->dbName : $database;
        $dsn = "mysql:host={$c['host']};port={$c['port']}" . ($db !== null ? ";dbname={$db}" : '');

        return new PDO($dsn, $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
}
