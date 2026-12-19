<?php

declare(strict_types=1);

namespace Wearepixel\Conversions;

enum Source: string
{
    case Website = 'website';
    case App = 'app';
    case PhoneCall = 'phone_call';
    case InStore = 'in_store';
    case Other = 'other';
}
