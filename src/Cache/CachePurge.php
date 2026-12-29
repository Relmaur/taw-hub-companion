<?php

declare(strict_types=1);

namespace TAW\HubCompanion\Cache;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clears this site's page caches (ADR-0007): the whole site's, never one URL,
 * in every layer found here, through each plugin's own public function or
 * action. The object cache is never flushed: it can hold the used nonces
 * ({@see \TAW\HubCompanion\Wire\ReplayStore}).
 *
 * A theme or plugin adds its own layer with the
 * `taw_hub_companion_cache_layers` filter: `['my-cdn' => fn () => …]`; an
 * exception says it failed.
 */
final class CachePurge
{
    /** @param (\Closure(string): int)|null $purgeHost sends the host's PURGE, answers its HTTP status */
    public function __construct(private ?\Closure $purgeHost = null)
    {
    }

    /**
     * @return array{purged: list<string>, failed: array<string, string>} the layers cleared, and why others weren't
     */
    public function run(): array
    {
        $purged = [];
        $failed = [];
        foreach ($this->layers() as $name => $purge) {
            // A plugin that prints would break the signed JSON answer.
            $level = ob_get_level();
            ob_start();
            try {
                $purge();
                $purged[] = $name;
            } catch (\Throwable $e) {
                $failed[$name] = $e->getMessage();
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }
        }

        return ['purged' => $purged, 'failed' => $failed];
    }

    /**
     * The layers this site has, plugins first, then the host's.
     *
     * @return array<string, callable(): mixed>
     */
    private function layers(): array
    {
        $layers = [];
        // Hummingbird: the first exists only while its page cache is on, and
        // fires the second (the host's cache) itself.
        foreach (['wphb_clear_page_cache', 'wphb_clear_cache_url'] as $action) {
            if (has_action($action) !== false) {
                $layers['hummingbird'] = static fn () => do_action($action);
                break;
            }
        }
        if (has_action('litespeed_purge_all') !== false) {
            $layers['litespeed'] = static fn () => do_action('litespeed_purge_all', 'TAW Companion');
        }
        foreach ([
            'wp-rocket'        => 'rocket_clean_domain',
            'w3-total-cache'   => 'w3tc_flush_posts', // its page cache; w3tc_flush_all() takes the object cache too
            'wp-super-cache'   => 'wp_cache_clear_cache',
            'wp-fastest-cache' => 'wpfc_clear_all_cache',
            'siteground'       => 'sg_cachepress_purge_cache',
        ] as $name => $function) {
            if (function_exists($function)) {
                $layers[$name] = static fn () => $function();
            }
        }
        // Hummingbird clears this one itself.
        if (!isset($layers['hummingbird']) && isset($_SERVER['WPMUDEV_HOSTED']) && ($_SERVER['WPMUDEV_HOSTING_ENV'] ?? '') === 'production') {
            $layers['wpmudev'] = function (): void {
                $status = $this->purgeHost !== null ? ($this->purgeHost)(home_url()) : self::purgeLocal(home_url());
                if ($status < 200 || $status >= 300) {
                    throw new \RuntimeException("the host's cache answered {$status} to PURGE");
                }
            };
        }

        $filtered = apply_filters('taw_hub_companion_cache_layers', $layers);
        if (!is_array($filtered)) {
            return $layers;
        }
        $out = [];
        foreach ($filtered as $name => $purge) {
            if (is_string($name) && is_callable($purge)) {
                $out[$name] = $purge;
            }
        }

        return $out;
    }

    /**
     * WPMU DEV hosting's static cache: PURGE on every path, sent to this very
     * server, as Hummingbird does it. The host name is the site's own, never the
     * request's.
     */
    private static function purgeLocal(string $home): int
    {
        $host = parse_url($home, PHP_URL_HOST);
        if (!is_string($host) || $host === '' || !function_exists('curl_init')) {
            throw new \RuntimeException('no host name, or no curl');
        }
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => 'https://' . $host . '/*',
            CURLOPT_CUSTOMREQUEST  => 'PURGE',
            CURLOPT_NOBODY         => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_RESOLVE        => [$host . ':443:127.0.0.1'],
        ]);
        $ok = curl_exec($ch);
        if ($ok === false) {
            throw new \RuntimeException("the host's cache didn't answer: " . curl_error($ch));
        }

        return (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    }
}
