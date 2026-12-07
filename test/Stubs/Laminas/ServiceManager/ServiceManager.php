<?php
declare(strict_types=1);

namespace Laminas\ServiceManager;

/**
 * Lightweight Laminas\ServiceManager\ServiceManager replacement: only the 'services' configuration.
 */
class ServiceManager implements ServiceLocatorInterface
{
    /** @var array<string,mixed> */
    private $services;

    public function __construct(array $config = [])
    {
        $this->services = $config['services'] ?? [];
    }

    public function get($name)
    {
        if (!$this->has($name)) {
            throw new \LogicException('Unexpected service: ' . $name);
        }
        return $this->services[$name];
    }

    public function has($name)
    {
        return array_key_exists($name, $this->services);
    }
}
