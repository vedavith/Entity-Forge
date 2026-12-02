<?php

namespace EntityForge\Tenant;

use Exception;

/**
 * @deprecated since 2.4.1 — TenantContext::getTenantId() throws the same exception
 *             when no tenant is set; use TenantContext::hasTenantId() to check.
 */
class TenantGuard
{
    /**
     * @throws Exception
     */
    public static function ensureTenant(): void
    {
        if (!TenantContext::hasTenantId()) {
            throw new Exception('Tenant ID is not set');
        }
    }
}