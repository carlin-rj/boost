<?php

declare(strict_types=1);

namespace Laravel\Boost\Mcp\Tools;

use Exception;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Laravel\Boost\Mcp\Tools\DatabaseSchema\SchemaDriverFactory;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class DatabaseSchema extends Tool
{
    /**
     * The tool's description.
     */
    protected string $description = 'Read the database schema for this application, including table names, columns, data types, indexes, foreign keys, and more.';

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'database' => $schema->string()
                ->description("Name of the database connection to dump (defaults to app's default connection, often not needed)"),
            'filter' => $schema->string()
                ->description('Filter the tables by name'),
        ];
    }

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $connection = $request->get('database') ?? config('database.default');
        $filter = $request->get('filter') ?? '';
        $cacheKey = "boost:mcp:database-schema:{$connection}:{$filter}";

        $schema = Cache::remember($cacheKey, 20, fn (): array => $this->getDatabaseStructure($connection, $filter));

        return Response::json($schema);
    }

    protected function getDatabaseStructure(?string $connection, string $filter = ''): array
    {
        return [
            'engine' => DB::connection($connection)->getDriverName(),
            'tables' => $this->getAllTablesStructure($connection, $filter),
            'global' => $this->getGlobalStructure($connection),
        ];
    }

    protected function getAllTablesStructure(?string $connection, string $filter = ''): array
    {
        $structures = [];

        foreach ($this->getAllTables($connection) as $table) {
            $tableName = $table['name'];

            if ($filter && ! str_contains(strtolower((string) $tableName), strtolower($filter))) {
                continue;
            }

            $structures[$tableName] = $this->getTableStructure($connection, $tableName);
        }

        return $structures;
    }

    protected function getAllTables(?string $connection): array
    {
        $schema = Schema::connection($connection);

        if (method_exists($schema, 'getTables')) {
            return $schema->getTables();
        }

        $db = DB::connection($connection);

        return match ($db->getDriverName()) {
            'sqlite' => array_map(
                fn (object $row): array => ['name' => $row->name],
                $db->select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
            ),
            'mysql', 'mariadb' => array_map(
                fn (object $row): array => ['name' => $row->name],
                $db->select("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")
            ),
            'pgsql' => array_map(
                fn (object $row): array => ['name' => $row->name],
                $db->select('SELECT tablename AS name FROM pg_tables WHERE schemaname = current_schema() ORDER BY tablename')
            ),
            'sqlsrv' => array_map(
                fn (object $row): array => ['name' => $row->name],
                $db->select("SELECT TABLE_NAME AS name FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")
            ),
            default => [],
        };
    }

    protected function getTableStructure(?string $connection, string $tableName): array
    {
        $driver = SchemaDriverFactory::make($connection);

        try {
            $columns = $this->getTableColumns($connection, $tableName);
            $indexes = $this->getTableIndexes($connection, $tableName);
            $foreignKeys = $this->getTableForeignKeys($connection, $tableName);
            $triggers = $driver->getTriggers($tableName);
            $checkConstraints = $driver->getCheckConstraints($tableName);

            return [
                'columns' => $columns,
                'indexes' => $indexes,
                'foreign_keys' => $foreignKeys,
                'triggers' => $triggers,
                'check_constraints' => $checkConstraints,
            ];
        } catch (Exception $exception) {
            Log::error('Failed to get table structure for: '.$tableName, [
                'error' => $exception->getMessage(),
                'trace' => $exception->getTraceAsString(),
            ]);

            return [
                'error' => 'Failed to get structure: '.$exception->getMessage(),
            ];
        }
    }

    protected function getTableColumns(?string $connection, string $tableName): array
    {
        $schema = Schema::connection($connection);

        if (method_exists($schema, 'getColumns')) {
            $columnDetails = [];
            foreach ($schema->getColumns($tableName) as $column) {
                $columnDetails[$column['name']] = [
                    'type' => $column['type_name'] ?? $column['type'] ?? 'unknown',
                ];
            }

            return $columnDetails;
        }

        $db = DB::connection($connection);
        $driver = $db->getDriverName();

        if ($driver === 'sqlite') {
            $quoted = str_replace('"', '""', $tableName);
            $rows = $db->select("PRAGMA table_info(\"{$quoted}\")");
            $columnDetails = [];
            foreach ($rows as $row) {
                $columnDetails[$row->name] = [
                    'type' => $row->type !== '' ? strtolower((string) $row->type) : 'text',
                    'nullable' => ! (bool) $row->notnull,
                    'default' => $row->dflt_value,
                ];
            }

            return $columnDetails;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $rows = $db->select(
                'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
                [$tableName]
            );
            $columnDetails = [];
            foreach ($rows as $row) {
                $columnDetails[$row->COLUMN_NAME] = [
                    'type' => $row->COLUMN_TYPE,
                    'nullable' => $row->IS_NULLABLE === 'YES',
                    'default' => $row->COLUMN_DEFAULT,
                ];
            }

            return $columnDetails;
        }

        if ($driver === 'pgsql') {
            $rows = $db->select(
                'SELECT column_name, data_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? ORDER BY ordinal_position',
                [$tableName]
            );
            $columnDetails = [];
            foreach ($rows as $row) {
                $columnDetails[$row->column_name] = [
                    'type' => $row->data_type,
                    'nullable' => $row->is_nullable === 'YES',
                    'default' => $row->column_default,
                ];
            }

            return $columnDetails;
        }

        $columns = $schema->getColumnListing($tableName);
        $columnDetails = [];

        foreach ($columns as $column) {
            try {
                $type = $schema->getColumnType($tableName, $column);
            } catch (Exception) {
                $type = 'unknown';
            }

            $columnDetails[$column] = [
                'type' => $type,
            ];
        }

        return $columnDetails;
    }

    protected function getTableIndexes(?string $connection, string $tableName): array
    {
        $schema = Schema::connection($connection);

        try {
            if (method_exists($schema, 'getIndexes')) {
                $indexes = $schema->getIndexes($tableName);
                $indexDetails = [];

                foreach ($indexes as $index) {
                    $indexDetails[$index['name']] = [
                        'columns' => Arr::get($index, 'columns'),
                        'type' => Arr::get($index, 'type'),
                        'is_unique' => Arr::get($index, 'unique', false),
                        'is_primary' => Arr::get($index, 'primary', false),
                    ];
                }

                return $indexDetails;
            }

            $db = DB::connection($connection);
            $driver = $db->getDriverName();

            if ($driver === 'sqlite') {
                return $this->getSqliteIndexes($db, $tableName);
            }

            if ($driver === 'mysql' || $driver === 'mariadb') {
                return $this->getMysqlIndexes($db, $tableName);
            }

            if ($driver === 'pgsql') {
                return $this->getPostgresIndexes($db, $tableName);
            }

            return [];
        } catch (Exception) {
            return [];
        }
    }

    protected function getTableForeignKeys(?string $connection, string $tableName): array
    {
        $schema = Schema::connection($connection);

        try {
            if (method_exists($schema, 'getForeignKeys')) {
                return $schema->getForeignKeys($tableName);
            }

            $db = DB::connection($connection);
            $driver = $db->getDriverName();

            if ($driver === 'sqlite') {
                $quoted = str_replace('"', '""', $tableName);
                $rows = $db->select("PRAGMA foreign_key_list(\"{$quoted}\")");
                $grouped = [];
                foreach ($rows as $row) {
                    $grouped[$row->id]['name'] = null;
                    $grouped[$row->id]['columns'][] = $row->from;
                    $grouped[$row->id]['foreign_table'] = $row->table;
                    $grouped[$row->id]['foreign_columns'][] = $row->to;
                    $grouped[$row->id]['on_update'] = strtolower((string) $row->on_update);
                    $grouped[$row->id]['on_delete'] = strtolower((string) $row->on_delete);
                }

                return array_values($grouped);
            }

            if ($driver === 'mysql' || $driver === 'mariadb') {
                $rows = $db->select(
                    'SELECT kcu.CONSTRAINT_NAME AS name, kcu.COLUMN_NAME AS column_name, kcu.REFERENCED_TABLE_NAME AS foreign_table, kcu.REFERENCED_COLUMN_NAME AS foreign_column, rc.UPDATE_RULE AS on_update, rc.DELETE_RULE AS on_delete
                     FROM information_schema.KEY_COLUMN_USAGE kcu
                     LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
                       ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
                     WHERE kcu.TABLE_SCHEMA = DATABASE() AND kcu.TABLE_NAME = ? AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
                     ORDER BY kcu.ORDINAL_POSITION',
                    [$tableName]
                );
                $grouped = [];
                foreach ($rows as $row) {
                    $grouped[$row->name]['name'] = $row->name;
                    $grouped[$row->name]['columns'][] = $row->column_name;
                    $grouped[$row->name]['foreign_table'] = $row->foreign_table;
                    $grouped[$row->name]['foreign_columns'][] = $row->foreign_column;
                    $grouped[$row->name]['on_update'] = strtolower((string) ($row->on_update ?? ''));
                    $grouped[$row->name]['on_delete'] = strtolower((string) ($row->on_delete ?? ''));
                }

                return array_values($grouped);
            }

            if ($driver === 'pgsql') {
                $rows = $db->select(
                    "SELECT tc.constraint_name AS name, kcu.column_name, ccu.table_name AS foreign_table, ccu.column_name AS foreign_column, rc.update_rule AS on_update, rc.delete_rule AS on_delete
                     FROM information_schema.table_constraints tc
                     JOIN information_schema.key_column_usage kcu
                       ON tc.constraint_name = kcu.constraint_name AND tc.table_schema = kcu.table_schema
                     JOIN information_schema.constraint_column_usage ccu
                       ON ccu.constraint_name = tc.constraint_name AND ccu.table_schema = tc.table_schema
                     LEFT JOIN information_schema.referential_constraints rc
                       ON rc.constraint_name = tc.constraint_name AND rc.constraint_schema = tc.table_schema
                     WHERE tc.constraint_type = 'FOREIGN KEY' AND tc.table_schema = current_schema() AND tc.table_name = ?",
                    [$tableName]
                );
                $grouped = [];
                foreach ($rows as $row) {
                    $grouped[$row->name]['name'] = $row->name;
                    $grouped[$row->name]['columns'][] = $row->column_name;
                    $grouped[$row->name]['foreign_table'] = $row->foreign_table;
                    $grouped[$row->name]['foreign_columns'][] = $row->foreign_column;
                    $grouped[$row->name]['on_update'] = strtolower((string) ($row->on_update ?? ''));
                    $grouped[$row->name]['on_delete'] = strtolower((string) ($row->on_delete ?? ''));
                }

                return array_values($grouped);
            }

            return [];
        } catch (Exception) {
            return [];
        }
    }

    protected function getGlobalStructure(?string $connection): array
    {
        $driver = SchemaDriverFactory::make($connection);

        return [
            'views' => $driver->getViews(),
            'stored_procedures' => $driver->getStoredProcedures(),
            'functions' => $driver->getFunctions(),
            'sequences' => $driver->getSequences(),
        ];
    }

    /**
     * @param  \Illuminate\Database\ConnectionInterface  $db
     * @return array<string, array<string, mixed>>
     */
    protected function getSqliteIndexes($db, string $tableName): array
    {
        $quoted = str_replace('"', '""', $tableName);
        $indexDetails = [];

        $primaryColumns = [];
        foreach ($db->select("PRAGMA table_info(\"{$quoted}\")") as $col) {
            if ((int) $col->pk > 0) {
                $primaryColumns[(int) $col->pk] = $col->name;
            }
        }
        if ($primaryColumns !== []) {
            ksort($primaryColumns);
            $indexDetails['primary'] = [
                'columns' => array_values($primaryColumns),
                'type' => null,
                'is_unique' => true,
                'is_primary' => true,
            ];
        }

        foreach ($db->select("PRAGMA index_list(\"{$quoted}\")") as $index) {
            $quotedIdx = str_replace('"', '""', (string) $index->name);
            $cols = array_map(
                fn (object $col): string => $col->name,
                $db->select("PRAGMA index_info(\"{$quotedIdx}\")")
            );
            $isPrimary = ($index->origin ?? '') === 'pk';

            if ($isPrimary) {
                $indexDetails['primary'] = [
                    'columns' => $cols,
                    'type' => null,
                    'is_unique' => true,
                    'is_primary' => true,
                ];
            } else {
                $indexDetails[$index->name] = [
                    'columns' => $cols,
                    'type' => null,
                    'is_unique' => (bool) $index->unique,
                    'is_primary' => false,
                ];
            }
        }

        return $indexDetails;
    }

    /**
     * @param  \Illuminate\Database\ConnectionInterface  $db
     * @return array<string, array<string, mixed>>
     */
    protected function getMysqlIndexes($db, string $tableName): array
    {
        $quoted = str_replace('`', '``', $tableName);
        $rows = $db->select("SHOW INDEX FROM `{$quoted}`");
        $indexDetails = [];

        foreach ($rows as $row) {
            $name = $row->Key_name;
            if (! isset($indexDetails[$name])) {
                $indexDetails[$name] = [
                    'columns' => [],
                    'type' => strtolower((string) ($row->Index_type ?? '')),
                    'is_unique' => ! (bool) $row->Non_unique,
                    'is_primary' => $name === 'PRIMARY',
                ];
            }
            $indexDetails[$name]['columns'][] = $row->Column_name;
        }

        return $indexDetails;
    }

    /**
     * @param  \Illuminate\Database\ConnectionInterface  $db
     * @return array<string, array<string, mixed>>
     */
    protected function getPostgresIndexes($db, string $tableName): array
    {
        $rows = $db->select(
            "SELECT
                ic.relname AS name,
                am.amname AS type,
                ix.indisunique AS is_unique,
                ix.indisprimary AS is_primary,
                ARRAY_AGG(a.attname ORDER BY array_position(ix.indkey, a.attnum)) AS columns
             FROM pg_index ix
             JOIN pg_class tc ON tc.oid = ix.indrelid
             JOIN pg_namespace n ON n.oid = tc.relnamespace
             JOIN pg_class ic ON ic.oid = ix.indexrelid
             JOIN pg_am am ON am.oid = ic.relam
             JOIN pg_attribute a ON a.attrelid = tc.oid AND a.attnum = ANY(ix.indkey)
             WHERE n.nspname = current_schema() AND tc.relname = ?
             GROUP BY ic.relname, am.amname, ix.indisunique, ix.indisprimary",
            [$tableName]
        );

        $indexDetails = [];
        foreach ($rows as $row) {
            $cols = is_string($row->columns)
                ? array_filter(explode(',', trim($row->columns, '{}')))
                : (array) $row->columns;

            $indexDetails[$row->name] = [
                'columns' => array_values($cols),
                'type' => $row->type,
                'is_unique' => (bool) $row->is_unique,
                'is_primary' => (bool) $row->is_primary,
            ];
        }

        return $indexDetails;
    }
}
