<?php

namespace Matscode\Paystack\Providers;

use Matscode\Paystack\Resources\BaseResource;
use Matscode\Paystack\Utility\HTTP\HTTPClient;

class ResourceContainer
{
    protected HTTPClient $httpClient;
    protected array $segments;

    public function __construct(HTTPClient $httpClient, array $segments)
    {
        $this->httpClient = $httpClient;
        $this->segments = $segments;
    }

    public function __get(string $name)
    {
        $newSegments = array_merge($this->segments, [$name]);

        $studlySegments = array_map('ucfirst', $newSegments);
        $class = 'Matscode\\Paystack\\Resources\\' . implode('\\', $studlySegments);

        if (class_exists($class)) {
            $reflection = new \ReflectionClass($class);
            if ($reflection->isInstantiable() && is_subclass_of($class, BaseResource::class)) {
                return new $class($this->httpClient);
            }
        }

        return new self($this->httpClient, $newSegments);
    }
}