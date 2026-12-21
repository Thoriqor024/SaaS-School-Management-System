<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class BackupService
{
    public const DIRECTORY = 'backups';

    public function directory(): string
    {
        $directory = Storage::disk('local')->path(self::DIRECTORY);

        if (! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder backup tidak dapat dibuat.');
        }

        return $directory;
    }

    /**
     * Build a zip archive with database rows and uploaded public files.
     *
     * @return array{name: string, path: string, size: int, photos: int, tables: int}
     */
    public function create(): array
    {
        $stamp = now()->format('Ymd-His');
        $name = 'siswahub-backup-'.$stamp.'.zip';
        $directory = $this->directory();
        $path = $directory.DIRECTORY_SEPARATOR.$name;
        $suffix = 1;
        while (file_exists($path)) {
            $name = 'siswahub-backup-'.$stamp.'-'.(++$suffix).'.zip';
            $path = $directory.DIRECTORY_SEPARATOR.$name;
        }

        $database = $this->dumpDatabase();
        $photos = [];
        $publicRoot = Storage::disk('public')->path('');
        if (is_dir($publicRoot)) {
            foreach ($this->files($publicRoot) as $file) {
                $photos[] = $file;
            }
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Arsip backup tidak dapat dibuat.');
        }

        try {
            $zip->addFromString('manifest.json', json_encode([
                'app' => config('app.name'),
                'created_at' => now()->toIso8601String(),
                'driver' => DB::connection()->getDriverName(),
                'tables' => array_map('count', $database),
                'photos' => count($photos),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $zip->addFromString('database.json', json_encode($database, JSON_UNESCAPED_UNICODE));

            foreach ($photos as $file) {
                $relative = str_replace('\\', '/', substr($file, strlen($publicRoot)));
                $relative = ltrim($relative, '/');
                if ($relative !== '') {
                    $zip->addFile($file, 'photos/'.$relative);
                }
            }

            $zip->close();
        } catch (\Throwable $e) {
            @unlink($path);

            throw $e;
        }

        return [
            'name' => $name,
            'path' => $path,
            'size' => (int) filesize($path),
            'photos' => count($photos),
            'tables' => count($database),
        ];
    }

    /**
     * Restore database rows and photos from a backup archive.
     *
     * @return array{tables: int, photos: int}
     */
    public function restore(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Arsip backup tidak dapat dibuka.');
        }

        try {
            $databaseJson = $zip->getFromName('database.json');
            if ($databaseJson === false) {
                throw new RuntimeException('Arsip backup tidak berisi data database.');
            }

            $database = json_decode($databaseJson, true);
            if (! is_array($database)) {
                throw new RuntimeException('Data database di arsip backup tidak valid.');
            }

            $publicRoot = Storage::disk('public')->path('');
            if (! is_dir($publicRoot)) {
                @mkdir($publicRoot, 0755, true);
            }

            $restoredPhotos = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (! str_starts_with($entry, 'photos/') || str_ends_with($entry, '/')) {
                    continue;
                }

                $relative = ltrim(substr($entry, 7), '/');
                if ($relative === '' || str_contains($relative, '..')) {
                    continue;
                }

                $contents = $zip->getFromIndex($i);
                if ($contents === false) {
                    continue;
                }

                $target = $publicRoot.DIRECTORY_SEPARATOR.$relative;
                $targetDir = dirname($target);
                if (! is_dir($targetDir)) {
                    @mkdir($targetDir, 0755, true);
                }

                file_put_contents($target, $contents);
                $restoredPhotos++;
            }
        } finally {
            $zip->close();
        }

        $existing = $this->tableNames();
        $tables = array_values(array_intersect(array_keys($database), $existing));
        $ordered = $this->sortTables($tables);
        $columns = [];
        foreach ($ordered as $table) {
            $columns[$table] = Schema::getColumnListing($table);
        }

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($ordered, $database, $columns) {
                // Children first so foreign keys stay satisfied even when the driver ignores the pragma.
                foreach (array_reverse($ordered) as $table) {
                    DB::table($table)->delete();
                }

                foreach ($ordered as $table) {
                    $rows = $database[$table] ?? [];
                    if (! is_array($rows) || $rows === []) {
                        continue;
                    }

                    foreach (array_chunk($rows, 200) as $chunk) {
                        $prepared = array_map(
                            fn ($row) => $this->prepareRow((array) $row, $columns[$table]),
                            $chunk
                        );
                        DB::table($table)->insert($prepared);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return ['tables' => count($ordered), 'photos' => $restoredPhotos];
    }

    /**
     * List saved backup archives, newest first.
     *
     * @return array<int, array{name: string, size: int, created_at: string}>
     */
    public function backups(): array
    {
        $directory = $this->directory();
        $files = glob($directory.DIRECTORY_SEPARATOR.'siswahub-backup-*.zip') ?: [];

        usort($files, fn ($a, $b) => (filemtime($b) <=> filemtime($a)) ?: strcmp(basename($b), basename($a)));

        return array_map(fn ($file) => [
            'name' => basename($file),
            'size' => (int) filesize($file),
            'created_at' => date('Y-m-d H:i:s', (int) filemtime($file)),
        ], $files);
    }

    public function find(string $name): ?string
    {
        $name = basename($name);
        if (! preg_match('/^siswahub-backup-[A-Za-z0-9._-]+\.zip$/', $name)) {
            return null;
        }

        $path = $this->directory().DIRECTORY_SEPARATOR.$name;

        return is_file($path) ? $path : null;
    }

    public function delete(string $name): bool
    {
        $path = $this->find($name);

        return $path !== null && @unlink($path);
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    private function dumpDatabase(): array
    {
        $tables = [];

        foreach ($this->tableNames() as $table) {
            $tables[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $tables;
    }

    /** @return array<int, string> */
    private function tableNames(): array
    {
        $names = collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn ($name) => str_starts_with($name, 'sqlite_'))
            ->values()
            ->all();

        sort($names);

        return $names;
    }

    /** @return array<int, string> */
    private function files(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Order tables so parents come before children.
     *
     * @param  array<int, string>  $tables
     * @return array<int, string>
     */
    private function sortTables(array $tables): array
    {
        $dependencies = [];

        foreach ($tables as $table) {
            $dependencies[$table] = [];
            try {
                foreach (Schema::getForeignKeys($table) as $foreignKey) {
                    $foreign = $foreignKey['foreign_table'] ?? null;
                    if ($foreign && $foreign !== $table && in_array($foreign, $tables, true)) {
                        $dependencies[$table][] = $foreign;
                    }
                }
            } catch (\Throwable) {
                // Ignore drivers or tables that do not expose foreign keys.
            }
        }

        $sorted = [];
        $visiting = [];
        $visit = function (string $table) use (&$visit, &$sorted, &$visiting, $dependencies): void {
            if (isset($sorted[$table]) || isset($visiting[$table])) {
                return;
            }

            $visiting[$table] = true;
            foreach ($dependencies[$table] as $parent) {
                $visit($parent);
            }
            unset($visiting[$table]);
            $sorted[$table] = true;
        };

        foreach ($tables as $table) {
            $visit($table);
        }

        return array_keys($sorted);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $columns
     * @return array<string, mixed>
     */
    private function prepareRow(array $row, array $columns): array
    {
        $driver = DB::connection()->getDriverName();
        $prepared = [];

        foreach ($row as $key => $value) {
            if (! in_array($key, $columns, true)) {
                continue;
            }

            if (is_bool($value)) {
                $value = $driver === 'pgsql' ? ($value ? 't' : 'f') : ($value ? 1 : 0);
            }

            $prepared[$key] = $value;
        }

        return $prepared;
    }
}
