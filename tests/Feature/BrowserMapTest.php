<?php

namespace Tests\Feature;

use Tests\TestCase;

class BrowserMapTest extends TestCase
{
    private function shellMapConfig(): mixed
    {
        $html = $this->get('/')->assertOk()->getContent();
        preg_match('#<script type="application/json" id="map-config">(.*?)</script>#s', $html, $m);

        return json_decode($m[1], true);
    }

    public function test_the_shell_gives_the_browser_key_and_map_id_but_never_the_server_key(): void
    {
        config([
            'services.google_maps.key' => 'server-secret',
            'services.google_maps.browser_key' => 'browser-public',
            'services.google_maps.map_id' => 'map123',
        ]);

        $this->assertSame(['key' => 'browser-public', 'map_id' => 'map123'], $this->shellMapConfig());
        $this->assertStringNotContainsString('server-secret', $this->get('/')->getContent());
    }

    public function test_no_map_unless_both_are_set(): void
    {
        config(['services.google_maps.browser_key' => 'browser-public', 'services.google_maps.map_id' => null]);
        $this->assertNull($this->shellMapConfig());

        config(['services.google_maps.browser_key' => null, 'services.google_maps.map_id' => 'map123']);
        $this->assertNull($this->shellMapConfig());
    }
}
