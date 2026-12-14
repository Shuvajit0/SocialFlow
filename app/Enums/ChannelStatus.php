<?php

namespace App\Enums;

enum ChannelStatus: string
{
    case Active = 'active';
    case NeedsReconnect = 'needs_reconnect';
    case Disconnected = 'disconnected';
}
