<?php

namespace App\Enums;

enum CouponScope: string
{
    case BOTH = 'both';
    case STORE = 'store';
    case EVENTS = 'events';
}
