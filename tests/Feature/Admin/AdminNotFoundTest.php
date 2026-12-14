<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

class AdminNotFoundTest extends TestCase
{
    public function test_custom_admin_prefix_renders_html_for_browser_requests(): void
    {
        config(['admin.prefix' => 'office']);

        $this->get('/office/missing-page')->assertNotFound()->assertHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function test_custom_admin_prefix_preserves_json_for_api_requests(): void
    {
        config(['admin.prefix' => 'office']);

        $this->getJson('/office/missing-page')->assertNotFound()->assertJsonPath('success', false);
    }
}
