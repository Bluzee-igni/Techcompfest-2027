<?php

namespace Tests\Feature;

use Tests\TestCase;

class SwaggerDocumentationTest extends TestCase
{
    public function test_docs_page_is_publicly_accessible(): void
    {
        $response = $this->get('/docs');

        $response->assertStatus(200);
        $response->assertSee('SwaggerUIBundle');
        $response->assertSee('/openapi.yaml');
    }

    public function test_swagger_redirects_to_docs(): void
    {
        $response = $this->get('/swagger');

        $response->assertRedirect('/docs');
    }

    public function test_api_docs_redirects_to_docs(): void
    {
        $response = $this->get('/api/docs');

        $response->assertRedirect('/docs');
    }

    public function test_openapi_yaml_is_served_with_correct_content_type(): void
    {
        $response = $this->get('/openapi.yaml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/yaml; charset=utf-8');
        $response->assertSee('Skin-Aware Fashion Assistant API');
    }
}
