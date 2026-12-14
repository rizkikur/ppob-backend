<?php

namespace Tests\Feature\Docs;

use Illuminate\Http\Request;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    public function test_root_returns_docs_portal(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('PPOB Backend Engine');
    }

    public function test_docs_portal_loads_successfully(): void
    {
        $response = $this->get('/docs');

        $response->assertStatus(200);
        $response->assertSee('PPOB Backend Engine');
        $response->assertSee('Interactive Swagger UI');
        $response->assertSee('OpenAPI 3.1');
        $response->assertSee('swagger-ui-bundle.js', false);
    }

    public function test_v2_docs_portal_loads_successfully(): void
    {
        $response = $this->get('/docs/v2');

        $response->assertStatus(200);
        $response->assertSee('PPOB Engine');
        $response->assertSee('v2 Editorial');
        $response->assertSee('Plus Jakarta Sans', false);
        $response->assertSee('Ikhtisar &amp; Arsitektur', false);
    }

    public function test_openapi_yaml_spec_endpoint_returns_valid_spec(): void
    {
        $response = $this->get('/docs/openapi.yaml');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/yaml; charset=utf-8');
        $response->assertSee('openapi: 3.1.0', false);
        $response->assertSee('title: PPOB Backend API', false);
        $response->assertSee('/home:', false);
        $response->assertSee('/products/operator-prefix:', false);
        $response->assertSee('/wallet/channels:', false);
    }

    public function test_openapi_yaml_download_parameter_triggers_attachment(): void
    {
        $response = $this->get('/docs/openapi.yaml?download=1');

        $response->assertStatus(200);
        $response->assertHeader('Content-Disposition');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('ppob-backend-openapi.yaml', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_postman_collection_download_endpoint_works(): void
    {
        $response = $this->get('/docs/postman/collection');

        $response->assertStatus(200);
        $response->assertHeader('Content-Disposition');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('PPOB_Backend.postman_collection.json', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_postman_environment_download_endpoint_works(): void
    {
        $response = $this->get('/docs/postman/environment');

        $response->assertStatus(200);
        $response->assertHeader('Content-Disposition');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('PPOB_Local.postman_environment.json', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_openapi_operations_match_registered_routes(): void
    {
        $spec = Yaml::parse($this->get('/docs/openapi.yaml')->assertOk()->getContent());
        $this->assertSame('/api/v1', $spec['servers'][0]['url']);
        $this->assertSame([['BearerAuth' => []]], $spec['paths']['/inquiry']['post']['security']);
        $this->assertArrayHasKey(202, $spec['paths']['/partner/transactions']['post']['responses']);

        foreach ($spec['paths'] as $path => $item) {
            $prefix = $item['servers'][0]['url'] ?? $spec['servers'][0]['url'];
            if (isset($item['$ref'])) {
                $target = str_replace('~1', '/', substr($item['$ref'], strlen('#/paths/')));
                $item = $spec['paths'][$target];
            }

            foreach (array_intersect(array_keys($item), ['get', 'post', 'put', 'patch', 'delete']) as $method) {
                $url = rtrim($prefix, '/').preg_replace('/\{[^}]+\}/', '1', $path);
                $route = app('router')->getRoutes()->match(Request::create($url, strtoupper($method)));
                $this->assertContains(strtoupper($method), $route->methods(), "{$method} {$url}");
            }
        }
    }

    public function test_postman_requests_match_registered_routes(): void
    {
        $collectionFile = $this->get('/docs/postman/collection')->assertOk()->baseResponse->getFile();
        $environmentFile = $this->get('/docs/postman/environment')->assertOk()->baseResponse->getFile();
        $collection = json_decode($collectionFile->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $environment = json_decode($environmentFile->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $variables = array_column($environment['values'], 'value', 'key');
        $this->assertSame('http://localhost:8000/api/v1', $variables['baseUrl']);
        $this->assertSame('http://localhost:8000', $variables['callbackBaseUrl']);

        foreach (array_column($collection['item'], 'item') as $folder) {
            foreach ($folder as $item) {
                $request = $item['request'];
                $url = strtr($request['url']['raw'], [
                    '{{baseUrl}}' => $variables['baseUrl'],
                    '{{callbackBaseUrl}}' => $variables['callbackBaseUrl'],
                ]);
                $route = app('router')->getRoutes()->match(Request::create($url, $request['method']));
                $this->assertContains($request['method'], $route->methods(), $url);
            }
        }
    }
}
