<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DatabaseManager;

/**
 * Builds the dynamic phpMyAdmin-style hierarchical navigation tree from live server metadata.
 */
final class NavigationTreeService
{
    public function __construct(private DatabaseManager $dbManager)
    {
    }

    /**
     * Returns tree data for all configured servers, expanding the active server/database/schema.
     */
    public function buildTree(
        string $activeServerId,
        string $activeDb = '',
        string $activeSchema = '',
        string $filter = ''
    ): array {
        $this->dbManager->autoConnectSavedServers();
        $servers = $this->dbManager->getAllServers();
        $filterLower = mb_strtolower(trim($filter));
        $nodes = [];

        foreach ($servers as $id => $srv) {
            $node = [
                'id' => $id,
                'name' => $srv['name'],
                'driver' => $srv['driver'],
                'host' => $srv['host'],
                'port' => $srv['port'],
                'connected' => (bool) $srv['connected'],
                'active' => ($id === $activeServerId),
                'databases' => [],
                'error' => null,
            ];

            if ($srv['connected'] || $id === $activeServerId) {
                try {
                    $driver = $this->dbManager->getDriver($id, $activeDb !== '' && $id === $activeServerId ? $activeDb : null);
                    $dbs = $driver->listDatabases();
                    foreach ($dbs as $dbRow) {
                        $dbName = (string) $dbRow['name'];
                        if ($filterLower !== '' && !str_contains(mb_strtolower($dbName), $filterLower) && $dbName !== $activeDb) {
                            continue;
                        }
                        $dbNode = [
                            'name' => $dbName,
                            'active' => ($id === $activeServerId && $dbName === $activeDb),
                            'supports_schemas' => $driver->supportsSchemas(),
                            'schemas' => [],
                            'tables' => [],
                            'views' => [],
                        ];

                        if ($id === $activeServerId && $dbName === $activeDb) {
                            $dbDriver = $this->dbManager->getDriver($id, $dbName);
                            if ($dbDriver->supportsSchemas()) {
                                $schemas = $dbDriver->listSchemas($dbName);
                                $targetSchema = $activeSchema !== '' ? $activeSchema : 'public';
                                foreach ($schemas as $schRow) {
                                    $schName = (string) $schRow['name'];
                                    $schNode = [
                                        'name' => $schName,
                                        'active' => ($schName === $targetSchema),
                                        'tables' => [],
                                        'views' => [],
                                        'sequences' => [],
                                    ];
                                    if ($schName === $targetSchema) {
                                        $schNode['tables'] = $this->filterObjects($dbDriver->listTables($dbName, $schName), $filterLower);
                                        $schNode['views'] = $this->filterObjects($dbDriver->listViews($dbName, $schName), $filterLower);
                                        $schNode['matviews'] = $this->filterObjects($dbDriver->listMaterializedViews($dbName, $schName), $filterLower);
                                        $schNode['sequences'] = $this->filterObjects($dbDriver->listSequences($dbName, $schName), $filterLower);
                                        $schNode['functions'] = $this->filterObjects($dbDriver->listFunctions($dbName, $schName), $filterLower);
                                    }
                                    $dbNode['schemas'][] = $schNode;
                                }
                            } else {
                                $dbNode['tables'] = $this->filterObjects($dbDriver->listTables($dbName), $filterLower);
                                $dbNode['views'] = $this->filterObjects($dbDriver->listViews($dbName), $filterLower);
                                $dbNode['functions'] = $this->filterObjects($dbDriver->listFunctions($dbName), $filterLower);
                            }
                        }

                        $node['databases'][] = $dbNode;
                    }
                    $node['connected'] = true;
                } catch (\Throwable $e) {
                    if (!str_starts_with($e->getMessage(), 'AUTH_REQUIRED:')) {
                        $node['error'] = $e->getMessage();
                    }
                }
            }

            $nodes[] = $node;
        }

        return $nodes;
    }

    /**
     * Dynamically loads children for a specific database or PostgreSQL schema node.
     */
    public function getNodeChildren(string $serverId, string $database, string $schema = ''): array
    {
        $driver = $this->dbManager->getDriver($serverId, $database);
        if ($driver->supportsSchemas()) {
            if ($schema === '') {
                $schemas = $driver->listSchemas($database);
                $out = [];
                foreach ($schemas as $sch) {
                    $out[] = [
                        'name' => (string) $sch['name'],
                        'active' => false,
                        'tables' => [],
                        'views' => [],
                        'matviews' => [],
                        'sequences' => [],
                        'functions' => [],
                    ];
                }
                return ['supports_schemas' => true, 'schemas' => $out];
            }
            return [
                'supports_schemas' => true,
                'schema' => $schema,
                'tables' => $driver->listTables($database, $schema),
                'views' => $driver->listViews($database, $schema),
                'matviews' => $driver->listMaterializedViews($database, $schema),
                'sequences' => $driver->listSequences($database, $schema),
                'functions' => $driver->listFunctions($database, $schema),
            ];
        }

        return [
            'supports_schemas' => false,
            'tables' => $driver->listTables($database),
            'views' => $driver->listViews($database),
            'functions' => $driver->listFunctions($database),
        ];
    }

    private function filterObjects(array $items, string $filterLower): array
    {
        if ($filterLower === '') {
            return $items;
        }
        return array_values(array_filter(
            $items,
            static fn (array $item): bool => str_contains(mb_strtolower((string) ($item['name'] ?? '')), $filterLower)
        ));
    }
}
