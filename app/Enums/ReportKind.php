<?php

namespace App\Enums;

enum ReportKind: string
{
    case Manual = 'manual';
    case Scheduled = 'scheduled';
}
