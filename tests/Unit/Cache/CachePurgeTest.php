<?php

declare(strict_types=1);

namespace TAW\HubCompanion\Tests\Unit\Cache;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use TAW\HubCompanion\Cache\CachePurge;
use TAW\HubCompanion\Rest\CacheController;
use TAW\HubCompanion\Tests\TestCase;

require_once __DIR__ . '/../../fixtures/rest-fakes.php';

/** ADR-0007: whole page caches, in every layer found, and a truthful answer. */
final class CachePurgeTest extends TestCase
{
    /** @var list<string> the hosts a PURGE went to */
    private array $hosts = [];

    protected function setUp(): void
    {
        parent::setUp();
        Functions\when('home_url')->justReturn('https://acme.test');
        // Never the object cache: it can hold the used nonces.
        Functions\expect('wp_cache_flush')->never();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['WPMUDEV_HOSTED'], $_SERVER['WPMUDEV_HOSTING_ENV']);
        parent::tearDown();
    }

    private function purge(int $status = 200): CachePurge
    {
        return new CachePurge(function (string $home) use ($status): int {
            $this->hosts[] = $home;

            return $status;
        });
    }

    public function test_a_site_without_a_cache_says_so(): void
    {
        $this->assertSame(['purged' => [], 'failed' => []], $this->purge()->run());

        $response = (new CacheController($this->purge()))->purge(new \WP_REST_Request('{}'));
        $this->assertSame(200, $response->get_status());
        $this->assertSame('{"purged":[],"failed":{}}', json_encode($response->get_data()));
    }

    public function test_hummingbirds_page_cache_is_cleared_once(): void
    {
        add_action('wphb_clear_page_cache', '__return_null');
        add_action('wphb_clear_cache_url', '__return_null');
        Actions\expectDone('wphb_clear_page_cache')->once()->withNoArgs();
        Actions\expectDone('wphb_clear_cache_url')->never(); // the first one fires it

        $this->assertSame(['hummingbird'], $this->purge()->run()['purged']);
    }

    public function test_hummingbird_with_its_page_cache_off_still_clears_the_hosts(): void
    {
        $_SERVER['WPMUDEV_HOSTED'] = '1';
        $_SERVER['WPMUDEV_HOSTING_ENV'] = 'production';
        add_action('wphb_clear_cache_url', '__return_null');
        Actions\expectDone('wphb_clear_cache_url')->once()->withNoArgs();

        $this->assertSame(['hummingbird'], $this->purge()->run()['purged']);
        $this->assertSame([], $this->hosts, 'Hummingbird asks the host itself');
    }

    public function test_the_hosts_cache_is_purged_only_on_its_production(): void
    {
        $_SERVER['WPMUDEV_HOSTED'] = '1';
        $_SERVER['WPMUDEV_HOSTING_ENV'] = 'staging';
        $this->assertSame([], $this->purge()->run()['purged']);

        $_SERVER['WPMUDEV_HOSTING_ENV'] = 'production';
        $this->assertSame(['wpmudev'], $this->purge()->run()['purged']);
        $this->assertSame(['https://acme.test'], $this->hosts, "the site's own address");
    }

    public function test_a_layer_that_fails_says_why_and_the_others_go_on(): void
    {
        $_SERVER['WPMUDEV_HOSTED'] = '1';
        $_SERVER['WPMUDEV_HOSTING_ENV'] = 'production';
        Functions\when('rocket_clean_domain')->alias(static function (): void {
            echo 'noise';
            throw new \RuntimeException('no disk');
        });
        ob_start();
        $result = $this->purge(405)->run();

        $this->assertSame('', ob_get_clean(), 'nothing a plugin prints reaches the answer');
        $this->assertSame([], $result['purged']);
        $this->assertSame(['wp-rocket' => 'no disk', 'wpmudev' => "the host's cache answered 405 to PURGE"], $result['failed']);
    }

    public function test_a_theme_adds_its_own_layer(): void
    {
        $ran = 0;
        Filters\expectApplied('taw_hub_companion_cache_layers')->once()->andReturn([
            'my-cdn' => static function () use (&$ran): void { $ran++; },
            'broken' => 'not callable at all',
        ]);

        $this->assertSame(['my-cdn'], $this->purge()->run()['purged']);
        $this->assertSame(1, $ran);
    }
}
