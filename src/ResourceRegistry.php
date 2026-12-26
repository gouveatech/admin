<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use InvalidArgumentException;

/** Immutable index that refuses ambiguous resource identifiers and routes at construction time. */
final class ResourceRegistry
{
    /** @var array<string, ResourceDefinition> */
    private array $byId = [];

    /** @param array<array-key, mixed> $resources */
    public function __construct(array $resources = [])
    {
        foreach ($resources as $resource) {
            if (!$resource instanceof ResourceDefinition || isset($this->byId[$resource->id])) {
                throw new InvalidArgumentException('Resource registry entries must be typed and have unique ids.');
            }
            $this->byId[$resource->id] = $resource;
        }
        $routes = [];
        foreach ($this->byId as $resource) {
            $route = strtolower($resource->route);
            if (isset($routes[$route])) {
                throw new InvalidArgumentException('Resource routes must be unique.');
            }
            $routes[$route] = true;
        }
    }

    /** @return list<ResourceDefinition> */
    public function all(): array
    {
        return array_values($this->byId);
    }

    public function get(string $id): ?ResourceDefinition
    {
        return $this->byId[$id] ?? null;
    }

    public function forRoute(string $route): ?ResourceDefinition
    {
        foreach ($this->byId as $resource) {
            if (strcasecmp($resource->route, $route) === 0) {
                return $resource;
            }
        }

        return null;
    }
}
