<?php

namespace App\Enums;

enum WorkplaceType: string
{
    case ONSITE = 'onsite';
    case HYBRID = 'hybrid';
    case REMOTE = 'remote';
}
