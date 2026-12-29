<?php

declare(strict_types=1);

namespace TAW\HubCompanion\Rest;

use TAW\HubCompanion\Config;
use TAW\HubCompanion\Http\SignatureGuard;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the `taw-hub/v1` routes (ADR-0003 Q5). Every route uses the same
 * {@see SignatureGuard} as its `permission_callback`.
 *
 *   GET  /health
 *   GET  /inventory
 *   GET  /inventory/checksums   ?slug&type
 *   GET  /vulnerabilities
 *   GET  /logs             ?limit&level&code&since
 *   GET  /content          ?types
 *   POST /framework/sync   {"dry_run": bool}
 *   POST /taw              {"command": string, "args": string[]}
 *   POST /keys/rotate
 *   POST /cache/purge   (ADR-0007)
 *   POST /content/publish/plan, PUT /content/publish/{id}/media, POST /content/publish/{id}/apply,
 *   GET  /content/publish/journals, POST /content/publish/undo   (ADR-0006; off unless the theme enables it)
 */
final class Routes
{
    public function __construct(
        private SignatureGuard $guard,
        private HealthController $health,
        private InventoryController $inventory,
        private ChecksumsController $checksums,
        private VulnerabilitiesController $vulnerabilities,
        private LogsController $logs,
        private ContentController $content,
        private FrameworkSyncController $frameworkSync,
        private TawController $taw,
        private KeysController $keys,
        private PublishController $publish,
        private CacheController $cache,
    ) {
    }

    public function register(): void
    {
        $ns    = Config::NAMESPACE;
        $guard = [$this->guard, 'check'];

        register_rest_route($ns, '/health', [
            'methods'             => 'GET',
            'callback'            => [$this->health, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/inventory', [
            'methods'             => 'GET',
            'callback'            => [$this->inventory, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/inventory/checksums', [
            'methods'             => 'GET',
            'callback'            => [$this->checksums, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/vulnerabilities', [
            'methods'             => 'GET',
            'callback'            => [$this->vulnerabilities, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/logs', [
            'methods'             => 'GET',
            'callback'            => [$this->logs, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/content', [
            'methods'             => 'GET',
            'callback'            => [$this->content, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/framework/sync', [
            'methods'             => 'POST',
            'callback'            => [$this->frameworkSync, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/taw', [
            'methods'             => 'POST',
            'callback'            => [$this->taw, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/keys/rotate', [
            'methods'             => 'POST',
            'callback'            => [$this->keys, 'handle'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/cache/purge', [
            'methods'             => 'POST',
            'callback'            => [$this->cache, 'purge'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/content/publish/plan', [
            'methods'             => 'POST',
            'callback'            => [$this->publish, 'plan'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/content/publish/(?P<id>[a-f0-9]{16})/media', [
            'methods'             => 'PUT',
            'callback'            => [$this->publish, 'media'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/content/publish/(?P<id>[a-f0-9]{16})/apply', [
            'methods'             => 'POST',
            'callback'            => [$this->publish, 'apply'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/content/publish/journals', [
            'methods'             => 'GET',
            'callback'            => [$this->publish, 'journals'],
            'permission_callback' => $guard,
        ]);

        register_rest_route($ns, '/content/publish/undo', [
            'methods'             => 'POST',
            'callback'            => [$this->publish, 'undo'],
            'permission_callback' => $guard,
        ]);
    }
}
