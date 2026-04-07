<?php

namespace App;

use PDO;

class Container
{
    private array $services = [];
    private array $singletons = [];

    public function __construct(private array $config = [])
    {
    }

    public function set(string $id, mixed $definition): void
    {
        $this->services[$id] = $definition;
    }

    public function get(string $id): mixed
    {
        // Return singleton if already resolved
        if (isset($this->singletons[$id])) {
            return $this->singletons[$id];
        }

        if (!isset($this->services[$id])) {
            throw new \RuntimeException("Service '{$id}' not found in container");
        }

        $definition = $this->services[$id];

        if (is_callable($definition)) {
            $instance = $definition($this);
        } else {
            $instance = $definition;
        }

        $this->singletons[$id] = $instance;
        return $instance;
    }

    public function has(string $id): bool
    {
        return isset($this->services[$id]);
    }

    public function getConfig(): array
    {
        return $this->config;
    }
}
