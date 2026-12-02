<?php

namespace Tests\Integration;

use EntityForge\Generator\Builder\MigrationBuilder;
use EntityForge\Generator\Schema\EntitySchema;
use EntityForge\Repository\BaseRepository;
use EntityForge\Tenant\TenantConnectionResolver;
use EntityForge\Tenant\TenantContext;

/** Table resolves to "widgets". */
class WidgetRepository extends BaseRepository {}

class RepositoryIntegrationTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $schema = new EntitySchema(['entity' => 'Widget', 'fields' => ['name' => 'string'], 'metadata' => true]);
        $this->connect()->exec((new MigrationBuilder())->buildUp($schema));
    }

    private function asTenant(string $tenantId): WidgetRepository
    {
        TenantContext::clear();
        TenantContext::setTenantId($tenantId);

        return new WidgetRepository($this->config());
    }

    public function test_reads_are_scoped_to_current_tenant(): void
    {
        $id = $this->asTenant('acme')->create(['name' => 'a-widget'])['id'];
        $this->asTenant('globex')->create(['name' => 'g-widget']);

        $acme = $this->asTenant('acme');
        $this->assertSame('a-widget', $acme->findById($id)['name'] ?? null);
        $this->assertCount(1, $acme->findAll());
        $this->assertCount(1, $acme->where(['name' => 'a-widget']));

        $this->assertNull($this->asTenant('globex')->findById($id));
    }

    public function test_update_with_identical_values_still_reports_a_match(): void
    {
        $repo = $this->asTenant('acme');
        $id   = $repo->create(['name' => 'same'])['id'];

        // Without FOUND_ROWS, MySQL reports 0 changed rows here.
        $this->assertTrue($repo->update($id, ['name' => 'same']));
    }

    public function test_update_and_delete_cannot_touch_another_tenants_row(): void
    {
        $id = $this->asTenant('acme')->create(['name' => 'mine'])['id'];

        $other = $this->asTenant('globex');
        $this->assertFalse($other->update($id, ['name' => 'stolen']));
        $this->assertFalse($other->delete($id));

        $acme = $this->asTenant('acme');
        $this->assertSame('mine', $acme->findById($id)['name'] ?? null);
        $this->assertTrue($acme->delete($id));
        $this->assertNull($acme->findById($id));
    }

    public function test_metadata_round_trip(): void
    {
        $repo = $this->asTenant('acme');
        $id   = $repo->create(['name' => 'meta'])['id'];

        $this->assertTrue($repo->setMeta($id, 'vat_number', 'GB123'));
        $this->assertTrue($repo->setMeta($id, 'tier', 'gold'));

        $this->assertSame('GB123', $repo->getMeta($id, 'vat_number'));
        $this->assertNull($repo->getMeta($id, 'missing'));
        $this->assertSame(['tier' => 'gold', 'vat_number' => 'GB123'], $repo->getAllMeta($id));
    }

    public function test_transaction_rollback_discards_writes(): void
    {
        $repo = $this->asTenant('acme');

        $repo->beginTransaction();
        $repo->create(['name' => 'temp']);
        $repo->rollback();

        $this->assertSame([], $repo->findAll());
    }

    protected function tearDown(): void
    {
        TenantConnectionResolver::flush();
        parent::tearDown();
    }
}
