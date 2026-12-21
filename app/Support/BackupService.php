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

    public const RETENTION = 7;

    /** Maximum number of files inside a backup archive that may be restored. */
    public const MAX_ARCHIVE_ENTRIES = 5000;

    /** Maximum declared uncompressed size of an archive that may be restored (512 MB). */
    public const MAX_UNCOMPRESSED_BYTES = 536870912;

    /**
     * Framework runtime tables. They are not dumped into backups and never
     * overwritten by a restore, so sessions, queues, migrations and reset
     * tokens stay untouched.
     */
    public const RUNTIME_TABLES = [
        'migrations',
        'sessions',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'password_reset_tokens',
    ];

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
     * Validate an archive without changing any data.
     *
     * @return array{tables: int, photos: int, driver: string|null, created_at: string|null}
     */
    public function inspect(string $path): array
    {
        $zip = $this->openArchive($path);

        try {
            $archive = $this->readArchive($zip);
        } finally {
            $zip->close();
        }

        $existing = $this->tableNames();
        $restorable = array_diff(array_keys($archive['database']), self::RUNTIME_TABLES);

        return [
            'tables' => count(array_intersect($restorable, $existing)),
            'photos' => count($archive['photos']),
            'driver' => $archive['manifest']['driver'] ?? null,
            'created_at' => $archive['manifest']['created_at'] ?? null,
        ];
    }

    /**
     * Restore database rows and photos from a backup archive.
     *
     * The database restore runs in one transaction and only touches tables
     * present in the archive. Photos are written after the transaction commits.
     *
     * @return array{tables: int, photos: int}
     */
    public function restore(string $path): array
    {
        $zip = $this->openArchive($path);

        try {
            $archive = $this->readArchive($zip);
            $database = $archive['database'];

            $existing = $this->tableNames();
            $tables = array_values(array_diff(
                array_intersect(array_keys($database), $existing),
                self::RUNTIME_TABLES
            ));
            $ordered = $this->sortTables($tables);

            $columns = [];
            foreach ($ordered as $table) {
                $columns[$table] = Schema::getColumnListing($table);
            }

            $driver = DB::connection()->getDriverName();
            $toggleForeignKeys = $this->togglesForeignKeys($driver);

            if ($toggleForeignKeys) {
                Schema::disableForeignKeyConstraints();
            }

            try {
                DB::transaction(function () use ($ordered, $database, $columns, $driver) {
                    // Children first so foreign keys stay satisfied even when
                    // the driver ignores the pragma (PostgreSQL runs them as-is).
                    foreach (array_reverse($ordered) as $table) {
                        DB::table($table)->delete();
                    }

                    foreach ($ordered as $table) {
                        $rows = $database[$table] ?? [];
                        if ($rows === []) {
                            continue;
                        }

                        // Keep parameter counts under PostgreSQL's 65535 limit.
                        $chunkSize = max(1, min(200, intdiv(30000, max(1, count($columns[$table])))));
                        foreach (array_chunk($rows, $chunkSize) as $chunk) {
                            DB::table($table)->insert($this->prepareRows($chunk, $columns[$table], $driver));
                        }
                    }
                });
            } finally {
                if ($toggleForeignKeys) {
                    Schema::enableForeignKeyConstraints();
                }
            }

            $publicRoot = Storage::disk('public')->path('');
            if (! is_dir($publicRoot)) {
                @mkdir($publicRoot, 0755, true);
            }

            $restoredPhotos = 0;
            foreach ($archive['photos'] as $photo) {
                $contents = $zip->getFromName($photo['entry']);
                if ($contents === false) {
                    continue;
                }

                $target = $publicRoot.DIRECTORY_SEPARATOR.$photo['relative'];
                $targetDir = dirname($target);
                if (! is_dir($targetDir)) {
                    @mkdir($targetDir, 0755, true);
                }

                if (file_put_contents($target, $contents) === false) {
                    throw new RuntimeException('Foto '.$photo['relative'].' tidak dapat ditulis.');
                }
                $restoredPhotos++;
            }
        } finally {
            $zip->close();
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

    /**
     * PostgreSQL cannot disable foreign keys for a non-superuser session, so
     * restores there rely on parent-first ordering instead of session pragmas.
     * SQLite and MySQL can safely turn the checks off around the transaction.
     */
    public function togglesForeignKeys(string $driver): bool
    {
        return in_array($driver, ['sqlite', 'mysql', 'mariadb'], true);
    }

    /**
     * Prepare rows for insert, dropping unknown columns and encoding booleans
     * in the form each driver accepts (PostgreSQL boolean columns need t/f).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $columns
     * @return array<int, array<string, mixed>>
     */
    public function prepareRows(array $rows, array $columns, ?string $driver = null): array
    {
        $driver ??= DB::connection()->getDriverName();

        return array_map(fn ($row) => $this->prepareRow((array) $row, $columns, $driver), $rows);
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    private function dumpDatabase(): array
    {
        $tables = [];

        foreach ($this->tableNames() as $table) {
            if (in_array($table, self::RUNTIME_TABLES, true)) {
                continue;
            }

            $tables[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $tables;
    }

    /** @return array<int, string> */
    private function tableNames(): array
    {
        $driver = DB::connection()->getDriverName();
        $currentSchema = null;

        if ($driver === 'pgsql') {
            try {
                $currentSchema = DB::selectOne('select current_schema() as schema')->schema ?? null;
            } catch (\Throwable) {
                $currentSchema = null;
            }
        }

        $names = collect(Schema::getTables())
            ->when($currentSchema !== null, fn ($tables) => $tables->filter(
                fn ($table) => ($table['schema'] ?? $currentSchema) === $currentSchema
            ))
            ->pluck('name')
            ->reject(fn ($name) => $driver === 'sqlite' && str_starts_with($name, 'sqlite_'))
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

    private function openArchive(string $path): ZipArchive
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Arsip backup tidak dapat dibuka.');
        }

        return $zip;
    }

    /**
     * Validate the archive structure and return the parsed payload.
     *
     * @return array{
     *     database: array<string, array<int, array<string, mixed>>>,
     *     photos: array<int, array{entry: string, relative: string}>,
     *     manifest: array<string, mixed>
     * }
     */
    private function readArchive(ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_ARCHIVE_ENTRIES) {
            throw new RuntimeException('Arsip backup berisi terlalu banyak file.');
        }

        $totalSize = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (! is_array($stat)) {
                throw new RuntimeException('Isi arsip backup tidak dapat dibaca.');
            }

            $totalSize += (int) ($stat['size'] ?? 0);
            if ($totalSize > self::MAX_UNCOMPRESSED_BYTES) {
                throw new RuntimeException('Ukuran isi arsip backup melebihi batas aman.');
            }
        }

        $manifestJson = $zip->getFromName('manifest.json');
        if ($manifestJson === false) {
            throw new RuntimeException('Arsip bukan backup SiswaHub: manifest tidak ditemukan.');
        }

        $manifest = json_decode($manifestJson, true);
        if (! is_array($manifest) || ! isset($manifest['tables']) || ! is_array($manifest['tables'])) {
            throw new RuntimeException('Manifest backup tidak valid.');
        }

        $databaseJson = $zip->getFromName('database.json');
        if ($databaseJson === false) {
            throw new RuntimeException('Arsip backup tidak berisi data database.');
        }

        $database = json_decode($databaseJson, true);
        if (! is_array($database) || $database === []) {
            throw new RuntimeException('Data database di arsip backup tidak valid.');
        }

        $cleanDatabase = [];
        foreach ($database as $table => $rows) {
            if (! is_string($table) || ! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                throw new RuntimeException('Nama tabel di arsip backup tidak valid.');
            }

            if (! is_array($rows)) {
                throw new RuntimeException('Data tabel '.$table.' di arsip backup tidak valid.');
            }

            foreach ($rows as $row) {
                if (! is_array($row)) {
                    throw new RuntimeException('Baris tabel '.$table.' di arsip backup tidak valid.');
                }

                foreach (array_keys($row) as $column) {
                    if (! is_string($column)) {
                        throw new RuntimeException('Kolom tabel '.$table.' di arsip backup tidak valid.');
                    }
                }
            }

            $cleanDatabase[$table] = $rows;
        }

        $photos = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (! str_starts_with($entry, 'photos/') || str_ends_with($entry, '/')) {
                continue;
            }

            $relative = ltrim(substr($entry, 7), '/');
            if ($relative === '' || str_starts_with($relative, '/') || str_contains($relative, '..')) {
                continue;
            }

            $photos[] = ['entry' => $entry, 'relative' => $relative];
        }

        return ['database' => $cleanDatabase, 'photos' => $photos, 'manifest' => $manifest];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $columns
     * @return array<string, mixed>
     */
    private function prepareRow(array $row, array $columns, string $driver): array
    {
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
