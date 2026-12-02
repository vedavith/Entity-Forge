<?php

namespace Tests\Repository;

use EntityForge\Database\Connection;
use EntityForge\Repository\BaseRepository;
use EntityForge\Tenant\TenantContext;
use Mockery;
use Mockery\MockInterface;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

/**
 * Concrete stub — table resolves to "widgets" (strips "Repository", lowercases, appends "s")
 */
class WidgetRepository extends BaseRepository {}

class BaseRepositoryTest extends TestCase
{
    /** @var MockInterface&PDO */
    private MockInterface $pdo;
    /** @var MockInterface&Connection */
    private MockInterface $connection;

    protected function setUp(): void
    {
        TenantContext::clear();
        $this->pdo = Mockery::mock(PDO::class);
        $this->connection = Mockery::mock(Connection::class);
        $this->connection->allows('getPdo')->andReturn($this->pdo);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        Mockery::close();
    }

    private function config(string $strategy = 'shared'): array
    {
        return [
            'tenancy'  => ['strategy' => $strategy],
            'database' => [
                'driver'   => 'mysql',
                'host'     => 'localhost',
                'port'     => 3306,
                'database' => 'app',
                'username' => 'root',
                'password' => 'root',
            ],
        ];
    }

    private function repo(string $strategy = 'shared'): WidgetRepository
    {
        /** @var Connection $conn */
        $conn = $this->connection;

        $repo = new class($this->config($strategy), $conn) extends WidgetRepository {
            public function __construct(array $config, Connection $conn)
            {
                $this->config     = $config;
                $this->connection = $conn;
                $this->table      = 'widgets'; // bypass ReflectionClass on anonymous class
            }
        };

        /** @var WidgetRepository $repo */
        return $repo;
    }

    public function test_table_name_resolves_to_widgets(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->with([])->andReturn(true);
        $stmt->allows('fetchAll')->with(PDO::FETCH_ASSOC)->andReturn([]);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets')
            ->andReturn($stmt);

        $results = $this->repo('database')->findAll();

        $this->assertIsArray($results);
    }

    public function test_find_all_shared_strategy_scopes_by_tenant(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->with(['tenant_id' => 'acme'])->once()->andReturn(true);
        $stmt->allows('fetchAll')->with(PDO::FETCH_ASSOC)->andReturn([['id' => 1]]);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets WHERE tenant_id = :tenant_id')
            ->andReturn($stmt);

        $results = $this->repo('shared')->findAll();

        $this->assertSame([['id' => 1]], $results);
    }

    public function test_find_all_database_strategy_no_tenant_scope(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->with([])->once()->andReturn(true);
        $stmt->allows('fetchAll')->with(PDO::FETCH_ASSOC)->andReturn([]);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets')
            ->andReturn($stmt);

        $results = $this->repo('database')->findAll();

        $this->assertSame([], $results);
    }

    public function test_find_by_id_shared_strategy_appends_tenant_clause(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->with(['id' => 5, 'tenant_id' => 'acme'])->once()->andReturn(true);
        $stmt->allows('fetch')->with(PDO::FETCH_ASSOC)->andReturn(['id' => 5, 'name' => 'Foo']);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets WHERE id = :id AND tenant_id = :tenant_id')
            ->andReturn($stmt);

        $result = $this->repo('shared')->findById(5);

        $this->assertSame(['id' => 5, 'name' => 'Foo'], $result);
    }

    public function test_find_by_id_returns_null_when_not_found(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('fetch')->with(PDO::FETCH_ASSOC)->andReturn(false);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets WHERE id = :id')
            ->andReturn($stmt);

        $result = $this->repo('database')->findById(99);

        $this->assertNull($result);
    }

    public function test_create_shared_strategy_injects_tenant_id(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')
            ->with(Mockery::on(fn($data) => isset($data['tenant_id']) && $data['tenant_id'] === 'acme'))
            ->once()
            ->andReturn(true);

        $this->pdo->allows('prepare')->andReturn($stmt);
        $this->pdo->allows('lastInsertId')->andReturn('42');

        $result = $this->repo('shared')->create(['name' => 'Alice']);

        $this->assertArrayHasKey('tenant_id', $result);
        $this->assertSame('acme', $result['tenant_id']);
        $this->assertSame(42, $result['id']);
    }

    public function test_create_database_strategy_does_not_inject_tenant_id(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')
            ->with(Mockery::on(fn($data) => !isset($data['tenant_id'])))
            ->once()
            ->andReturn(true);

        $this->pdo->allows('prepare')->andReturn($stmt);
        $this->pdo->allows('lastInsertId')->andReturn('7');

        $result = $this->repo('database')->create(['name' => 'Alice']);

        $this->assertArrayNotHasKey('tenant_id', $result);
        $this->assertSame(7, $result['id']);
    }

    public function test_update_shared_strategy_appends_tenant_clause(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('rowCount')->andReturn(1);

        $this->pdo->allows('prepare')
            ->with('UPDATE widgets SET name = :name WHERE id = :id AND tenant_id = :tenant_id')
            ->andReturn($stmt);

        $result = $this->repo('shared')->update(1, ['name' => 'Bob']);

        $this->assertTrue($result);
    }

    public function test_delete_shared_strategy_appends_tenant_clause(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('rowCount')->andReturn(1);

        $this->pdo->allows('prepare')
            ->with('DELETE FROM widgets WHERE id = :id AND tenant_id = :tenant_id')
            ->andReturn($stmt);

        $result = $this->repo('shared')->delete(1);

        $this->assertTrue($result);
    }

    public function test_where_shared_strategy_includes_tenant_scope(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')
            ->with(['status' => 'active', 'tenant_id' => 'acme'])
            ->once()
            ->andReturn(true);
        $stmt->allows('fetchAll')->with(PDO::FETCH_ASSOC)->andReturn([]);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets WHERE status = :status AND tenant_id = :tenant_id')
            ->andReturn($stmt);

        $results = $this->repo('shared')->where(['status' => 'active']);

        $this->assertSame([], $results);
    }

    public function test_update_returns_false_when_no_row_matched(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('rowCount')->andReturn(0);
        $this->pdo->allows('prepare')->andReturn($stmt);

        $this->assertFalse($this->repo('shared')->update(99, ['name' => 'Bob']));
    }

    public function test_delete_returns_false_when_no_row_matched(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('rowCount')->andReturn(0);
        $this->pdo->allows('prepare')->andReturn($stmt);

        $this->assertFalse($this->repo('shared')->delete(99));
    }

    public function test_update_throws_on_empty_data(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/at least one column/');

        $this->repo('database')->update(1, []);
    }

    public function test_where_with_no_conditions_omits_where_clause(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->with([])->once()->andReturn(true);
        $stmt->allows('fetchAll')->with(PDO::FETCH_ASSOC)->andReturn([]);

        $this->pdo->allows('prepare')->with('SELECT * FROM widgets')->andReturn($stmt);

        $this->assertSame([], $this->repo('database')->where([]));
    }

    public function test_create_throws_on_invalid_column_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Invalid column name/');

        $this->repo('database')->create(['name; DROP TABLE widgets--' => 'bad']);
    }

    public function test_where_throws_on_invalid_column_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Invalid column name/');

        $this->repo('database')->where(['col name' => 'value']);
    }

    public function test_update_throws_on_invalid_column_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Invalid column name/');

        $this->repo('database')->update(1, ['`injected`' => 'value']);
    }

    public function test_resolve_table_name_derives_from_class_name(): void
    {
        $repo = (new \ReflectionClass(WidgetRepository::class))->newInstanceWithoutConstructor();

        $result = \Closure::bind(fn() => $this->resolveTableName(), $repo, BaseRepository::class)();

        $this->assertSame('widgets', $result);
    }

    // ── getMeta ────────────────────────────────────────────────────────────────

    public function test_get_meta_shared_strategy_scopes_by_tenant(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->with(['path' => '$.vat_number', 'id' => 1, 'tenant_id' => 'acme'])->once()->andReturn(true);
        $stmt->allows('fetchColumn')->andReturn('BE0123456789');

        $this->pdo->allows('prepare')
            ->with("SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata, :path)) FROM widgets WHERE id = :id AND tenant_id = :tenant_id")
            ->andReturn($stmt);

        $result = $this->repo('shared')->getMeta(1, 'vat_number');

        $this->assertSame('BE0123456789', $result);
    }

    public function test_get_meta_returns_null_when_not_found(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('fetchColumn')->andReturn(false);

        $this->pdo->allows('prepare')
            ->with("SELECT JSON_UNQUOTE(JSON_EXTRACT(metadata, :path)) FROM widgets WHERE id = :id")
            ->andReturn($stmt);

        $result = $this->repo('database')->getMeta(1, 'vat_number');

        $this->assertNull($result);
    }

    public function test_get_meta_throws_on_invalid_key(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Invalid metadata key/');

        $this->repo('database')->getMeta(1, 'bad key!');
    }

    // ── setMeta ────────────────────────────────────────────────────────────────

    public function test_set_meta_shared_strategy_patches_json(): void
    {
        TenantContext::setTenantId('acme');

        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);

        $this->pdo->allows('prepare')
            ->with("UPDATE widgets SET metadata = JSON_MERGE_PATCH(COALESCE(metadata, '{}'), :patch) WHERE id = :id AND tenant_id = :tenant_id")
            ->andReturn($stmt);

        $result = $this->repo('shared')->setMeta(1, 'vat_number', 'BE0123');

        $this->assertTrue($result);
    }

    public function test_set_meta_database_strategy_no_tenant_scope(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);

        $this->pdo->allows('prepare')
            ->with("UPDATE widgets SET metadata = JSON_MERGE_PATCH(COALESCE(metadata, '{}'), :patch) WHERE id = :id")
            ->andReturn($stmt);

        $result = $this->repo('database')->setMeta(1, 'vat_number', 'BE0123');

        $this->assertTrue($result);
    }

    public function test_set_meta_throws_on_invalid_key(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Invalid metadata key/');

        $this->repo('database')->setMeta(1, 'bad key!', 'value');
    }

    // ── getAllMeta ─────────────────────────────────────────────────────────────

    public function test_get_all_meta_decodes_json_column(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('fetch')->with(PDO::FETCH_ASSOC)->andReturn([
            'id'       => 1,
            'metadata' => '{"vat_number":"BE0123","fiscal_year":"Apr"}',
        ]);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets WHERE id = :id')
            ->andReturn($stmt);

        $result = $this->repo('database')->getAllMeta(1);

        $this->assertSame(['vat_number' => 'BE0123', 'fiscal_year' => 'Apr'], $result);
    }

    public function test_get_all_meta_returns_empty_when_metadata_null(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('fetch')->with(PDO::FETCH_ASSOC)->andReturn(['id' => 1, 'metadata' => null]);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets WHERE id = :id')
            ->andReturn($stmt);

        $this->assertSame([], $this->repo('database')->getAllMeta(1));
    }

    public function test_get_all_meta_returns_empty_when_row_not_found(): void
    {
        $stmt = Mockery::mock(PDOStatement::class);
        $stmt->allows('execute')->once()->andReturn(true);
        $stmt->allows('fetch')->with(PDO::FETCH_ASSOC)->andReturn(false);

        $this->pdo->allows('prepare')
            ->with('SELECT * FROM widgets WHERE id = :id')
            ->andReturn($stmt);

        $this->assertSame([], $this->repo('database')->getAllMeta(99));
    }

    public function test_transaction_methods_delegate_to_pdo(): void
    {
        $this->pdo->allows('beginTransaction')->once()->andReturn(true);
        $this->pdo->allows('commit')->once()->andReturn(true);
        $this->pdo->allows('rollBack')->once()->andReturn(true);

        $repo = $this->repo('database');
        $repo->beginTransaction();
        $repo->commit();
        $repo->rollback();

        $this->assertTrue(true);
    }
}
