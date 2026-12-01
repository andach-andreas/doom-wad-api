<?php

namespace Tests\Api;

use Tests\TestCase;

/** The generated OpenAPI spec and both sets of docs must keep building. */
class OpenApiSpecTest extends TestCase
{
    public function test_spec_describes_both_endpoints(): void
    {
        $spec = $this->getJson('/docs/api.json')->assertOk()->json();

        $this->assertStringStartsWith('3.1', $spec['openapi']);
        $this->assertSame(['/v1/zip/{zip}', '/v1/wad/{wad}'], array_keys($spec['paths']));

        foreach ($spec['paths'] as $path => $operations) {
            $this->assertSame(['200', '300', '404'], array_map('strval', array_keys($operations['get']['responses'])), $path);
        }

        foreach (['ZipResource', 'WadResource', 'MapResource', 'DemoResource'] as $schema) {
            $this->assertArrayHasKey($schema, $spec['components']['schemas']);
        }
    }

    public function test_docs_pages_render(): void
    {
        $this->get('/docs/api')->assertOk();
        $this->get('/endpoints')->assertOk()->assertSee('/docs/api.json');
        $this->get('/endpoints/zip')->assertOk();
        $this->get('/endpoints/wad')->assertOk();
        $this->get('/endpoints/nope')->assertNotFound();
    }
}
