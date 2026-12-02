<?php

namespace Tests\Integration;

use EntityForge\Database\Connection;
use PDOException;

class ConnectionIntegrationTest extends IntegrationTestCase
{
    public function test_mysql_connection_uses_utf8mb4_and_round_trips_emoji(): void
    {
        $pdo = (new Connection($this->dbConfig()))->getPdo();

        $this->assertSame('utf8mb4', $pdo->query('SELECT @@character_set_connection')->fetchColumn());

        $pdo->exec('CREATE TABLE notes (body VARCHAR(20)) CHARACTER SET utf8mb4');
        $pdo->prepare('INSERT INTO notes (body) VALUES (?)')->execute(['ok 🚀']);
        $this->assertSame('ok 🚀', $pdo->query('SELECT body FROM notes')->fetchColumn());
    }

    public function test_charset_can_be_overridden(): void
    {
        $pdo = (new Connection(['charset' => 'latin1'] + $this->dbConfig()))->getPdo();

        $this->assertSame('latin1', $pdo->query('SELECT @@character_set_connection')->fetchColumn());
    }

    public function test_connection_failure_keeps_the_pdo_exception(): void
    {
        try {
            new Connection(['password' => 'definitely-wrong-' . bin2hex(random_bytes(4))] + $this->dbConfig());
            $this->fail('Connection with a wrong password succeeded.');
        } catch (\Exception $e) {
            $this->assertStringStartsWith('DB Connection failed:', $e->getMessage());
            $this->assertInstanceOf(PDOException::class, $e->getPrevious());
        }
    }
}
