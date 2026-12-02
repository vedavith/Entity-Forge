<?php

namespace EntityForge\Tenant;

use Exception;

class TenantContext
{
    /** Tenant IDs end up in database names and DSNs, so keep them to a safe charset. */
    public const ID_PATTERN = '/^[a-zA-Z0-9_-]+$/';

    private static ?string $tenantId = null;

    public static function setTenantId(string $tenantId): void
    {
        if (!preg_match(self::ID_PATTERN, $tenantId)) {
            throw new \InvalidArgumentException(
                "Invalid tenant ID '{$tenantId}': only letters, numbers, hyphens, and underscores are allowed."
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
     * @throws Exception
     */
    public static function getTenantId(): ?string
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