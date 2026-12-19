<?php

/**
 * This file is part of Milpa Agent — long-running coding sessions for the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/agent
 */

declare(strict_types=1);

namespace Milpa\Agent;

use Milpa\EventStore\FileEventStore;

/**
 * Keep provider messages and the logical window independent in both physical formats.
 * Every reader understands mixed logs. New rows use the original wire format by default.
 */
final class SessionFile
{
    /** Opt in to adaptive list deltas only when all consumers can read them. */
    public static function open(string $path, bool $writeV2 = false): FileEventStore
    {
        $lists = [SessionEvent::ModelCalled->value => ['messages', 'window']];

        return new FileEventStore($path, internLists: $lists, deltaLists: $lists, writeV2: $writeV2);
    }
}
