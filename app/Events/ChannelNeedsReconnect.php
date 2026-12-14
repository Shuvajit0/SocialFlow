<?php

namespace App\Events;

use App\Models\Channel;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The channel's token is invalid; the user must reconnect it.
 * Notification listeners are added later.
 */
class ChannelNeedsReconnect
{
    use Dispatchable;

    public function __construct(public Channel $channel, public string $reason) {}
}
