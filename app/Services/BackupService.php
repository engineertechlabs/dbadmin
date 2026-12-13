<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Wraps native MariaDB and PostgreSQL backup/restore utilities using safe proc_open argument arrays.
 * Credentials are passed via environment or 0600 temporary PGPASSFILE — never in CLI arguments.
 */
final class BackupService
{
    public function __construct(private TemporaryFileManager $tmpManager)
    {
    }

    public function getAvailableUtilities(): array
    {
        $bins = ['mariadb-dump', 'mysqldump', 'mariadb', 'mysql', 'pg_dump', 'pg_restore', 'psql'];
        $found = [];
        foreach ($bins as $bin) {
            $found[$bin] = $this->findBinary($bin);
        }
        return $found;
    }

    public function findBinary(string $name): ?string
    {
        $isWin = PHP_OS_FAMILY === 'Windows';
        $ext = $isWin ? '.exe' : '';
        $candidates = [];

        $pathEnv = getenv('PATH');
        if (is_string($pathEnv) && $pathEnv !== '') {
            foreach (explode(PATH_SEPARATOR, $pathEnv) as $dir) {
                if ($dir !== '') {
                    $candidates[] = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name . $ext;
                }
            }
        }

        if ($isWin) {
            $candidates = array_merge($candidates, [
                'C:\\xampp\\mysql\\bin\\' . $name . '.exe',
                'C:\\laragon\\bin\\mysql\\' . $name . '.exe',
            ]);
            foreach (glob('C:\\Program Files\\PostgreSQL\\*\\bin\\' . $name . '.exe') ?: [] as $pgBin) {
                $candidates[] = $pgBin;
            }
        } else {
            $candidates = array_merge($candidates, [
                '/usr/bin/' . $name,
                '/usr/local/bin/' . $name,
                '/opt/homebrew/bin/' . $name,
                '/opt/lampp/bin/' . $name,
            ]);
        }

        foreach (array_unique($candidates) as $path) {
            if (is_file($path) && ($isWin || is_executable($path))) {
                return $path;
            }
        }
        return null;
    }

    public function createNativeBackup(
        array $serverConfig,
        string $username,
        string $password,
        string $database,
        string $mode = 'full',
        ?string $table = null
    ): string {
        $driver = (string) ($serverConfig['driver'] ?? 'mariadb');
        $host = (string) ($serverConfig['host'] ?? '127.0.0.1');
        $port = (string) ($serverConfig['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));

        if ($driver === 'pgsql') {
            $bin = $this->findBinary('pg_dump');
            if ($bin === null) {
                throw new \RuntimeException('pg_dump binary not found.');
            }
            $outFile = $this->tmpManager->createTempFile('pgbackup_', $mode === 'custom' ? 'dump' : 'sql');
            $pgPass = $this->createPgPassFile($host, $port, $database, $username, $password);

            $args = [$bin, '-h', $host, '-p', $port, '-U', $username, '-d', $database, '-f', $outFile];
            if ($mode === 'custom') {
                $args[] = '-Fc';
            } elseif ($mode === 'schema') {
                $args[] = '--schema-only';
            } elseif ($mode === 'data') {
                $args[] = '--data-only';
            }
            if ($table !== null && $table !== '') {
                $args[] = '-t';
                $args[] = $table;
            }

            try {
                $this->runProcess($args, ['PGPASSFILE' => $pgPass]);
            } finally {
                $this->tmpManager->remove($pgPass);
            }
            return $outFile;
        }

        $bin = $this->findBinary('mariadb-dump') ?? $this->findBinary('mysqldump');
        if ($bin === null) {
            throw new \RuntimeException('mariadb-dump / mysqldump binary not found.');
        }
        $outFile = $this->tmpManager->createTempFile('mybackup_', 'sql');
        $args = [$bin, '-h', $host, '-P', $port, '-u', $username, '--single-transaction', '--result-file=' . $outFile];
        if ($mode === 'schema') {
            $args[] = '--no-data';
        } elseif ($mode === 'data') {
            $args[] = '--no-create-info';
        }
        $args[] = $database;
        if ($table !== null && $table !== '') {
            $args[] = $table;
        }

        $this->runProcess($args, ['MYSQL_PWD' => $password]);
        return $outFile;
    }

    public function restoreNativeBackup(
        array $serverConfig,
        string $username,
        string $password,
        string $database,
        string $filePath,
        bool $isCustomFormat = false
    ): void {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('Backup file is not readable.');
        }
        $driver = (string) ($serverConfig['driver'] ?? 'mariadb');
        $host = (string) ($serverConfig['host'] ?? '127.0.0.1');
        $port = (string) ($serverConfig['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));

        if ($driver === 'pgsql') {
            $pgPass = $this->createPgPassFile($host, $port, $database, $username, $password);
            try {
                if ($isCustomFormat) {
                    $bin = $this->findBinary('pg_restore');
                    if ($bin === null) {
                        throw new \RuntimeException('pg_restore binary not found.');
                    }
                    $args = [$bin, '-h', $host, '-p', $port, '-U', $username, '-d', $database, $filePath];
                    $this->runProcess($args, ['PGPASSFILE' => $pgPass]);
                } else {
                    $bin = $this->findBinary('psql');
                    if ($bin === null) {
                        throw new \RuntimeException('psql binary not found.');
                    }
                    $args = [$bin, '-h', $host, '-p', $port, '-U', $username, '-d', $database, '-v', 'ON_ERROR_STOP=1', '-f', $filePath];
                    $this->runProcess($args, ['PGPASSFILE' => $pgPass]);
                }
            } finally {
                $this->tmpManager->remove($pgPass);
            }
            return;
        }

        $bin = $this->findBinary('mariadb') ?? $this->findBinary('mysql');
        if ($bin === null) {
            throw new \RuntimeException('mariadb / mysql binary not found.');
        }
        $args = [$bin, '-h', $host, '-P', $port, '-u', $username, $database];
        $this->runProcess($args, ['MYSQL_PWD' => $password], $filePath);
    }

    private function createPgPassFile(string $host, string $port, string $db, string $user, string $pass): string
    {
        $pgPass = $this->tmpManager->createTempFile('pgpass_', 'conf');
        $escape = static fn (string $v): string => str_replace(['\\', ':'], ['\\\\', '\\:'], $v);
        $line = implode(':', [$escape($host), $escape($port), $escape($db), $escape($user), $escape($pass)]) . "\n";
        file_put_contents($pgPass, $line, LOCK_EX);
        @chmod($pgPass, 0600);
        return $pgPass;
    }

    /** @param string[] $args */
    private function runProcess(array $args, array $extraEnv = [], ?string $stdinFile = null): void
    {
        $basePath = (string) (getenv('PATH') ?: ($_ENV['PATH'] ?? ''));
        $extraPath = PHP_OS_FAMILY === 'Windows'
            ? ''
            : '/usr/local/bin:/usr/bin:/bin:/opt/homebrew/bin:/opt/lampp/bin';
        $mergedPath = $extraPath !== ''
            ? ($basePath !== '' ? $basePath . PATH_SEPARATOR . $extraPath : $extraPath)
            : $basePath;
        $env = array_merge($_ENV, $extraEnv, $mergedPath !== '' ? ['PATH' => $mergedPath] : []);
        $descriptors = [
            0 => $stdinFile !== null ? ['file', $stdinFile, 'r'] : ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = proc_open($args, $descriptors, $pipes, null, $env);
        if (!is_resource($proc)) {
            throw new \RuntimeException('Failed to launch database utility process.');
        }
        if ($stdinFile === null && isset($pipes[0])) {
            fclose($pipes[0]);
        }
        $stdout = isset($pipes[1]) ? stream_get_contents($pipes[1]) : '';
        $stderr = isset($pipes[2]) ? stream_get_contents($pipes[2]) : '';
        if (isset($pipes[1])) fclose($pipes[1]);
        if (isset($pipes[2])) fclose($pipes[2]);

        $exitCode = proc_close($proc);
        if ($exitCode !== 0) {
            throw new \RuntimeException(trim((string) $stderr) ?: trim((string) $stdout) ?: "Utility exited with code {$exitCode}");
        }
    }
}
