<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/Integration/IntegrationTestCase.php';

if (!function_exists('getallheaders')) {
    function getallheaders(): array
    {
        return [];
    }
}
