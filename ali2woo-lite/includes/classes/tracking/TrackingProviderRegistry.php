<?php

/**
 * Registry of order tracking providers registered by add-ons.
 *
 * @author Ali2Woo Team
 */

namespace AliNext_Lite;;

class TrackingProviderRegistry
{
    private static ?self $instance = null;

    /**
     * @var array<string, TrackingProviderInterface>
     */
    private array $providers = [];

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function register(TrackingProviderInterface $provider): bool
    {
        $id = trim($provider->getId());

        if ($id === '' || isset($this->providers[$id])) {
            return false;
        }

        $this->providers[$id] = $provider;

        return true;
    }

    public function hasProviders(): bool
    {
        return !empty($this->providers);
    }

    public function hasCapability(string $capability): bool
    {
        foreach ($this->providers as $provider) {
            if (in_array($capability, $provider->getCapabilities(), true)) {
                return true;
            }
        }

        return false;
    }

    public function getProvider(string $id): ?TrackingProviderInterface
    {
        return $this->providers[$id] ?? null;
    }

    /**
     * @return array<string, TrackingProviderInterface>
     */
    public function getProviders(): array
    {
        return $this->providers;
    }

    /**
     * Intended for tests only.
     */
    public function reset(): void
    {
        $this->providers = [];
    }
}
