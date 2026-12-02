<?php

namespace Tests\Integration;

use EntityForge\Database\Connection;
use EntityForge\Database\MigrationRunner;
use EntityForge\Tenant\TenantProvisioner;
use PDO;

class MigrationIntegrationTest extends IntegrationTestCase
{
    private string $workDir;
    private string $originalDir;
    /** @var array<int, string> */
    private array $output = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->workDir = sys_get_temp_dir() . '/ef_it_mig_' . bin2hex(random_bytes(4));
        mkdir($this->workDir . '/database/migrations', 0755, true);
        file_put_contents(
            $this->workDir . '/database/migrations/2026_01_01_000000_0001_create_things_table.up.sql',
            'CREATE TABLE things (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50));'
        );
        file_put_contents(
            $this->workDir . '/database/migrations/2026_01_01_000000_0001_create_things_table.down.sql',
            'DROP TABLE IF EXISTS things;'
        );

        // TenantProvisioner reads migrations from the relative 'database/migrations'
        $this->originalDir = (string) getcwd();
        chdir($this->workDir);
    }

    protected function tearDown(): void
    {
        if (isset($this->originalDir)) {
            chdir($this->originalDir);
        }
        if (isset($this->workDir)) {
            array_map('unlink', glob($this->workDir . '/database/migrations/*') ?: []);
            rmdir($this->workDir . '/database/migrations');
            rmdir($this->workDir . '/database');
            rmdir($this->workDir);
        }
        parent::tearDown();
    }

    private function runner(): MigrationRunner
    {
        return new MigrationRunner(new Connection($this->dbConfig()), function (string $m): void {
            $this->output[] = $m;
        });
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        return $pdo->query("SHOW TABLES LIKE '{$table}'")->fetchColumn() !== false;
    }

    public function test_run_is_idempotent_and_rollback_reverses_it(): void
    {
        $this->runner()->run('database/migrations');
        $this->assertTrue($this->tableExists($this->connect(), 'things'));

        $this->runner()->run('database/migrations');
        $this->assertContains('Skipped (already executed): 2026_01_01_000000_0001_create_things_table.up.sql', $this->output);

        $this->runner()->rollback('database/migrations');
        $this->assertFalse($this->tableExists($this->connect(), 'things'));
        $this->assertSame(0, (int) $this->connect()->query('SELECT COUNT(*) FROM migrations')->fetchColumn());
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->runner()->run('database/migrations', true);

        $this->assertFalse($this->tableExists($this->connect(), 'things'));
        $this->assertFalse($this->tableExists($this->connect(), 'migrations'));
    }

    public function test_provisioner_creates_and_drops_hyphenated_tenant_database(): void
    {
        $tenantDb    = "{$this->dbName}_acme-co";
        $provisioner = new TenantProvisioner(['database' => $this->dbConfig()]);

        // The provisioner's MigrationRunner echoes its progress
        $this->expectOutputRegex('/Executed: 2026_01_01_000000_0001_create_things_table\.up\.sql/');

        try {
            $provisioner->create('acme-co');
            $this->assertTrue($this->tableExists($this->connect($tenantDb), 'things'));
        } finally {
            $provisioner->drop('acme-co');
        }

        $exists = $this->root->query("SHOW DATABASES LIKE '{$tenantDb}'")->fetchColumn();
        $this->assertFalse($exists);
    }
}
