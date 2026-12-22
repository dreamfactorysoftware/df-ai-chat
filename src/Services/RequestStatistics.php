<?php

declare(strict_types=1);

namespace DreamFactory\Core\AIChat\Services;

use DreamFactory\Core\Statistics\InternalHop;

/**
 * Request statistics (request statistics for administrators and licence reports) for the tool calls a chat turn
 * makes to this server's own API.
 */
final class RequestStatistics
{
    /**
     * Headers that mark one outgoing tool call as part of the current chat request: the trace id always, the
     * internal-call header only when $url is on this server. Empty when the installed df-core has no request
     * statistics. Called once per outgoing call, since the internal-call header expires after a few minutes.
     *
     * @return array<string,string>
     */
    public static function internalCallHeaders(string $url, int $chatServiceId = 0): array
    {
        if (!class_exists(InternalHop::class)) {
            return [];
        }
        try {
            return InternalHop::headersFor('chat', $url, $chatServiceId);
        } catch (\Throwable $e) {
            return [];
        }
    }
}
