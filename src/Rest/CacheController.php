<?php

declare(strict_types=1);

namespace TAW\HubCompanion\Rest;

use TAW\HubCompanion\Cache\CachePurge;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * `POST /taw-hub/v1/cache/purge`: clears the site's page caches (ADR-0007).
 * It takes no parameters. Answers `{"purged": [names], "failed": {name: why}}`;
 * `purged` empty and `failed` empty = no page cache it knows was found.
 */
final class CacheController
{
    public function __construct(private CachePurge $purge)
    {
    }

    /** @param \WP_REST_Request<array<string, mixed>> $request */
    public function purge(\WP_REST_Request $request): \WP_REST_Response
    {
        try {
            $result = $this->purge->run();
        } catch (\Throwable) {
            return new \WP_REST_Response(['error' => 'internal_error'], 500);
        }

        return new \WP_REST_Response(['purged' => $result['purged'], 'failed' => (object) $result['failed']]);
    }
}
