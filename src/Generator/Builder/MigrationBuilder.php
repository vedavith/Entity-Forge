<?php

namespace EntityForge\Generator\Builder;

use EntityForge\Generator\Schema\EntitySchema;
use EntityForge\Support\Str;

class MigrationBuilder
{
    /**
     * @param array<string, string> $pkMap     entity name → primary key column, used to resolve FK targets
     * @param string                $strategy  tenancy strategy: 'shared' adds tenant_id, 'database' omits it
     */
    public function buildUp(EntitySchema $schema, array $pkMap = [], string $strategy = 'shared'): string
    {
        $table     = Str::toTableName($schema->getEntityName());
        $fields    = $schema->getFields();
        $relations = $schema->getRelations();
        $indexes   = $schema->getIndexes();

        $fkColumns = array_values($relations['belongsTo'] ?? []);

        $definitions = ['id INT AUTO_INCREMENT PRIMARY KEY'];

        $shared = $strategy === 'shared';

        if ($shared) {
            $definitions[] = 'tenant_id VARCHAR(255) NOT NULL';
            // Indexes every tenant-scoped query (leftmost tenant_id) and is the
            // target that child tables' tenant-safe foreign keys reference.
            $definitions[] = "UNIQUE INDEX uix_{$table}_tenant_id_id (tenant_id, id)";
        }

        // "timestamps": true — let MySQL fill these; BaseRepository never sets them.
        $timestampDefaults = $schema->hasTimestamps() ? [
            'created_at' => 'created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at' => 'updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        ] : [];

        foreach ($fields as $name => $type) {
            if ($name === 'id' || $name === 'tenant_id' || in_array($name, $fkColumns, true)) {
                continue;
            }
            $definitions[] = $timestampDefaults[$name] ?? $this->mapColumn($name, $type);
        }

        foreach ($relations['belongsTo'] ?? [] as $refEntity => $fkColumn) {
            $refTable   = Str::toTableName($refEntity);
            $refPk      = $pkMap[$refEntity] ?? 'id';
            $constraint = "fk_{$table}_{$fkColumn}";
            $definitions[] = "{$fkColumn} INT NOT NULL";
            // Shared strategy: include tenant_id so a row can only reference a
            // parent owned by the same tenant.
            $definitions[] = $shared
                ? "CONSTRAINT {$constraint} FOREIGN KEY (tenant_id, {$fkColumn}) REFERENCES {$refTable}(tenant_id, {$refPk})"
                : "CONSTRAINT {$constraint} FOREIGN KEY ({$fkColumn}) REFERENCES {$refTable}({$refPk})";
        }

        if ($schema->hasMetadata()) {
            $definitions[] = 'metadata JSON NULL';
        }

        foreach ($indexes as $index) {
            $unique  = $index['unique'] ?? false;
            $columns = $index['columns'];

            if ($unique && $strategy === 'shared') {
                $columns = array_unique(array_merge(['tenant_id'], $columns));
            }

            $cols   = implode(', ', $columns);
            $slug   = implode('_', $columns);
            $type   = $unique ? 'UNIQUE INDEX' : 'INDEX';
            $prefix = $unique ? 'uix' : 'idx';
            $definitions[] = "{$type} {$prefix}_{$table}_{$slug} ({$cols})";
        }

        $body = implode(",\n    ", $definitions);

        return <<<SQL
CREATE TABLE {$table} (
    {$body}
);
SQL;
    }

    public function buildDown(EntitySchema $schema): string
    {
        $table = Str::toTableName($schema->getEntityName());
        return "DROP TABLE IF EXISTS {$table};";
    }

    private function mapColumn(string $name, string $type): string
    {
        $sqlType = match ($type) {
            'int'      => 'INT',
            'string'   => 'VARCHAR(255)',
            'float'    => 'FLOAT',
            'bool'     => 'BOOLEAN',
            'datetime' => 'DATETIME',
            default    => 'TEXT'
        };

        return "{$name} {$sqlType}";
    }
}
