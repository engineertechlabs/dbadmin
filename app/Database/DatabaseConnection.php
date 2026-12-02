<?php

declare(strict_types=1);

namespace App\Database;

/**
 * Value object representing a database connection configuration and active credentials.
 */
final class DatabaseConnection
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $driver,
        public readonly string $host,
        public readonly int $port,
        public readonly string $username,
        private readonly string $password,
        public readonly string $database = '',
        public readonly string $charset = ''
    ) {
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function toSafeArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'driver' => $this->driver,
            'host' => $this->host,
            'port' => $this->port,
            'username' => $this->username,
            'database' => $this->database,
            'charset' => $this->charset,
        ];
    }

    public function withDatabase(string $database): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->driver,
            $this->host,
            $this->port,
            $this->username,
            $this->password,
            $database,
            $this->charset
        );
    }
}
