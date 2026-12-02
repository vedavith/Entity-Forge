<?php

namespace EntityForge\Tenant\Resolver;

use EntityForge\Tenant\TenantResolverInterface;
use Exception;

class HeaderTenantResolver implements TenantResolverInterface
{

    private string $headerKey;

    public function __construct(string $headerKey = 'X-Tenant-ID')
    {
        $this->headerKey = $headerKey;
    }

    /**
     * @param array<string, mixed> $context
     * @throws Exception
     */
    public function resolve(array $context): string
    {
        // HTTP header names are case-insensitive (PHP-FPM reports X-Tenant-Id, not X-Tenant-ID)
        $headers = array_change_key_case($context['headers'] ?? [], CASE_LOWER);
        $value   = $headers[strtolower($this->headerKey)] ?? null;

        if ($value === null) {
            throw new Exception("Tenant header '{$this->headerKey}' not found.");
        }

        return (string) $value;
    }
}