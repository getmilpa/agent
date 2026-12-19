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
use Milpa\EventStore\ProjectedReplayInterface;

/**
 * Open a file ledger with the sharing policy for session events. Provider messages and the
 * logical window have separate meanings. They can reuse repeated list items within each field
 * without ever changing what a caller sees or what the writer persists (decision 0653).
 */
final class SessionFile
{
    /** The original single-argument constructor remains sufficient with an older event store. */
    public static function open(string $path): FileEventStore
    {
        $options = interface_exists(ProjectedReplayInterface::class)
            ? ['internLists' => [SessionEvent::ModelCalled->value => ['messages', 'window']]]
            : [];

        return new FileEventStore($path, ...$options);
    }
}
