<?php

namespace EntityForge\Config;
use Exception;

class ConfigValidator
{
    private const REQUIRED_DB_KEYS = ['driver', 'host', 'port', 'database', 'username', 'password'];
    private const STRATEGIES       = ['shared', 'database'];
    private const RESOLVERS        = ['header', 'subdomain', 'jwt', 'session'];

    /**
     * @param array<string, mixed> $config
     * @throws Exception
     */
    public function validate(array $config): void
    {
        if (!isset($config['tenancy']['enabled'])) {
            throw new Exception("Missing 'tenancy.enabled' in config");
        }

        foreach (self::REQUIRED_DB_KEYS as $key) {
            if (!isset($config['database'][$key])) {
                throw new Exception("Missing 'database.{$key}' in config");
            }
        }

        // Unknown values used to fail late (TenantConnectionResolver) or, worse,
        // silently disable tenant scoping in BaseRepository.
        $this->assertOneOf($config, 'strategy', self::STRATEGIES);
        $this->assertOneOf($config, 'resolver', self::RESOLVERS);

        if (($config['tenancy']['resolver'] ?? null) === 'jwt' && empty($config['tenancy']['jwt_public_key'])) {
            throw new Exception("'tenancy.jwt_public_key' is required when tenancy.resolver is 'jwt'");
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param array<int, string>   $allowed
     * @throws Exception
     */
    private function assertOneOf(array $config, string $key, array $allowed): void
    {
        if (!isset($config['tenancy'][$key])) {
            return; // defaults apply: strategy=shared, resolver=header
        }

        $value = $config['tenancy'][$key];

        if (!in_array($value, $allowed, true)) {
            $shown = is_scalar($value) ? (string) $value : get_debug_type($value);
            throw new Exception(
                "Invalid 'tenancy.{$key}': '{$shown}'. Expected one of: " . implode(', ', $allowed)
            );
        }
    }
}