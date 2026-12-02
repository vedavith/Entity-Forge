<?php

namespace Tests\Integration;

use EntityForge\Generator\Builder\MigrationBuilder;
use EntityForge\Generator\Schema\EntitySchema;
use PDO;
use PDOException;

class GeneratedSchemaIntegrationTest extends IntegrationTestCase
{
    private PDO $pdo;
    private MigrationBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo     = $this->connect();
        $this->builder = new MigrationBuilder();
    }

    /** @param array<string, mixed> $schema */
    private function migrate(array $schema, string $strategy = 'shared'): void
    {
        $this->pdo->exec($this->builder->buildUp(new EntitySchema($schema), [], $strategy));
    }

    private function usersAndPosts(string $strategy = 'shared'): void
    {
        $this->migrate([
            'entity'  => 'User',
            'fields'  => ['email' => 'string'],
            'indexes' => [['columns' => ['email'], 'unique' => true]],
        ], $strategy);
        $this->migrate([
            'entity'    => 'Post',
            'fields'    => ['title' => 'string'],
            'relations' => ['belongsTo' => ['User' => 'user_id']],
        ], $strategy);
    }

    public function test_shared_fk_rejects_reference_to_another_tenants_row(): void
    {
        $this->usersAndPosts();
        $this->pdo->exec("INSERT INTO users (tenant_id, email) VALUES ('a', 'x@a'), ('b', 'x@b')");

        $this->pdo->exec("INSERT INTO posts (tenant_id, title, user_id) VALUES ('a', 'ok', 1)");

        try {
            $this->pdo->exec("INSERT INTO posts (tenant_id, title, user_id) VALUES ('a', 'bad', 2)");
            $this->fail('Cross-tenant foreign key reference was accepted.');
        } catch (PDOException $e) {
            $this->assertSame(1452, $e->errorInfo[1] ?? null); // FK constraint fails
        }
    }

    public function test_shared_unique_index_is_per_tenant(): void
    {
        $this->usersAndPosts();

        // Same email in two tenants is fine…
        $this->pdo->exec("INSERT INTO users (tenant_id, email) VALUES ('a', 'x@x'), ('b', 'x@x')");

        // …but not twice in one tenant.
        $this->expectException(PDOException::class);
        $this->pdo->exec("INSERT INTO users (tenant_id, email) VALUES ('a', 'x@x')");
    }

    public function test_shared_tenant_query_uses_an_index(): void
    {
        $this->usersAndPosts();

        $plan = $this->pdo->query("EXPLAIN SELECT * FROM posts WHERE tenant_id = 'a'")->fetch(PDO::FETCH_ASSOC);

        $this->assertNotEmpty($plan['key'] ?? null, 'tenant_id lookup did a full table scan');
    }

    public function test_database_strategy_schema_is_accepted(): void
    {
        $this->usersAndPosts('database');
        $this->pdo->exec("INSERT INTO users (email) VALUES ('x@a')");
        $this->pdo->exec("INSERT INTO posts (title, user_id) VALUES ('ok', 1)");

        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn());
    }

    public function test_timestamps_are_filled_by_mysql(): void
    {
        $this->migrate(['entity' => 'Note', 'fields' => ['body' => 'string'], 'timestamps' => true]);

        $this->pdo->exec("INSERT INTO notes (tenant_id, body) VALUES ('a', 'first')");
        $row = $this->pdo->query('SELECT created_at, updated_at FROM notes')->fetch(PDO::FETCH_ASSOC);

        $this->assertNotNull($row['created_at']);
        $this->assertNotNull($row['updated_at']);
    }

    public function test_metadata_column_accepts_json(): void
    {
        $this->migrate(['entity' => 'Account', 'fields' => ['name' => 'string'], 'metadata' => true]);

        $this->pdo->exec("INSERT INTO accounts (tenant_id, name, metadata) VALUES ('a', 'n', '{\"k\": 1}')");

        $this->assertSame('1', $this->pdo->query("SELECT JSON_EXTRACT(metadata, '$.k') FROM accounts")->fetchColumn());
    }
}
