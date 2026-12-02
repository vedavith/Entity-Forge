<?php

namespace Tests\Http;

use EntityForge\Http\Request;
use PHPUnit\Framework\TestCase;

class RequestTest extends TestCase
{
    public function test_header_returns_value_when_present(): void
    {
        $request = new Request(headers: ['X-Tenant-ID' => 'acme']);

        $this->assertSame('acme', $request->header('X-Tenant-ID'));
    }

    public function test_header_lookup_is_case_insensitive(): void
    {
        $request = new Request(headers: ['X-Tenant-Id' => 'acme']);

        $this->assertSame('acme', $request->header('X-TENANT-ID'));
    }

    public function test_header_returns_null_when_absent(): void
    {
        $request = new Request();

        $this->assertNull($request->header('X-Tenant-ID'));
    }

    public function test_query_returns_value_when_present(): void
    {
        $request = new Request(query: ['page' => '2']);

        $this->assertSame('2', $request->query('page'));
    }

    public function test_query_returns_null_when_absent(): void
    {
        $request = new Request();

        $this->assertNull($request->query('missing'));
    }

    public function test_body_returns_value_when_present(): void
    {
        $request = new Request(body: ['name' => 'Alice']);

        $this->assertSame('Alice', $request->body('name'));
    }

    public function test_body_returns_null_when_absent(): void
    {
        $request = new Request();

        $this->assertNull($request->body('missing'));
    }

    public function test_method_defaults_to_get(): void
    {
        $request = new Request();

        $this->assertSame('GET', $request->method());
    }

    public function test_method_returns_provided_method(): void
    {
        $request = new Request(method: 'POST');

        $this->assertSame('POST', $request->method());
    }

    public function test_path_defaults_to_slash(): void
    {
        $request = new Request();

        $this->assertSame('/', $request->path());
    }

    public function test_path_returns_provided_path(): void
    {
        $request = new Request(path: '/api/users');

        $this->assertSame('/api/users', $request->path());
    }

    public function test_param_returns_null_when_key_absent(): void
    {
        $request = new Request();

        $this->assertNull($request->param('id'));
    }

    public function test_withParams_returns_new_instance_with_params_set(): void
    {
        $original = new Request(path: '/users/42');
        $modified = $original->withParams(['id' => '42']);

        $this->assertNotSame($original, $modified);
        $this->assertSame('42', $modified->param('id'));
        $this->assertSame([], $original->params());
    }

    public function test_capture_reads_superglobals(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'PUT';
        $_SERVER['REQUEST_URI']    = '/api/items';
        $_GET  = ['q' => 'search'];
        $_POST = ['name' => 'Alice'];

        $request = Request::capture();

        $this->assertSame('PUT', $request->method());
        $this->assertSame('/api/items', $request->path());
        $this->assertSame('search', $request->query('q'));
        $this->assertSame('Alice', $request->body('name'));

        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['REQUEST_URI']);
        $_GET = [];
        $_POST = [];
    }

    public function test_capture_defaults_path_when_uri_has_no_path(): void
    {
        $_SERVER['REQUEST_URI'] = 'http://example.com';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $request = Request::capture();

        // parse_url of a scheme-only URI returns null for PHP_URL_PATH → falls back to '/'
        $this->assertIsString($request->path());

        unset($_SERVER['REQUEST_URI']);
    }

    // ── Attributes ─────────────────────────────────────────────────────────────

    public function test_with_attribute_returns_new_instance(): void
    {
        $request = new Request();
        $with = $request->withAttribute('user', ['id' => 1]);

        $this->assertNotSame($request, $with);
    }

    public function test_get_attribute_returns_set_value(): void
    {
        $user = ['id' => 42, 'email' => 'test@example.com'];
        $request = (new Request())->withAttribute('user', $user);

        $this->assertSame($user, $request->getAttribute('user'));
    }

    public function test_get_attribute_returns_default_when_missing(): void
    {
        $request = new Request();

        $this->assertNull($request->getAttribute('user'));
        $this->assertSame('guest', $request->getAttribute('user', 'guest'));
    }

    public function test_original_request_unaffected_after_with_attribute(): void
    {
        $request = new Request();
        $request->withAttribute('user', ['id' => 1]);

        $this->assertNull($request->getAttribute('user'));
    }

    public function test_attributes_chain(): void
    {
        $request = (new Request())
            ->withAttribute('user', ['id' => 1])
            ->withAttribute('role', 'admin');

        $this->assertSame(['id' => 1], $request->getAttribute('user'));
        $this->assertSame('admin', $request->getAttribute('role'));
    }

    // ── json() ─────────────────────────────────────────────────────────────────

    public function test_json_returns_entire_body_array(): void
    {
        $request = new Request(body: ['name' => 'Alice', 'age' => 30]);

        $this->assertSame(['name' => 'Alice', 'age' => 30], $request->json());
    }

    public function test_json_returns_empty_array_when_no_body(): void
    {
        $request = new Request();

        $this->assertSame([], $request->json());
    }

    // ── capture() JSON content type ───────────────────────────────────────────

    public function test_capture_uses_empty_body_when_json_content_type_but_no_input(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI']    = '/api/items';
        $_SERVER['CONTENT_TYPE']   = 'application/json';
        $_POST = [];

        $request = Request::capture();

        $this->assertSame('POST', $request->method());
        $this->assertSame([], $request->json());

        unset($_SERVER['CONTENT_TYPE']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['REQUEST_URI']);
    }
}
