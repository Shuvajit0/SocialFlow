<?php

namespace App\Enums;

enum PostSource: string
{
    case Manual = 'manual';
    case Agent = 'agent';
    case Rss = 'rss';
}
