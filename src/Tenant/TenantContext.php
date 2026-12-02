<?php

namespace EntityForge\Tenant;

use Exception;

class TenantContext
{
    /**
     * Tenant IDs end up in database names and DSNs, so keep them to a safe charset.
     * 64 chars = MySQL's identifier limit, and fits the tenants.tenant_id column.
     */
    public const ID_PATTERN = '/^[a-zA-Z0-9_-]{1,64}$/';

    private static ?string $tenantId = null;

    public static function setTenantId(string $tenantId): void
    {
        if (!preg_match(self::ID_PATTERN, $tenantId)) {
            throw new \InvalidArgumentException(
                "Invalid tenant ID '{$tenantId}': use 1-64 letters, numbers, hyphens, or underscores."
            );
        }

        if (self::$tenantId !== null) {
            throw new \LogicException(
                'TenantContext is already set. Call RequestLifecycle::begin() before handling a new request.'
            );
        }

        self::$tenantId = $tenantId;
    }

    /**
     * Never returns null: use hasTenantId() to check without throwing.
     *
     * @throws Exception when no tenant is set
     */
    public static function getTenantId(): string
    {
        if (self::$tenantId === null) {
            throw new Exception('Tenant ID is not set');
        }

        return self::$tenantId;
    }

    public static function hasTenantId(): bool
    {
        return self::$tenantId !== null;
    }

    public static function clear(): void
    {
        self::$tenantId = null;
    }
}