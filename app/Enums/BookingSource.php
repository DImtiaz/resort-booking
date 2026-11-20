<?php

namespace App\Enums;

enum BookingSource: string
{
    case Phone = 'phone';
    case WalkIn = 'walk_in';
    case Agent = 'agent';
    case Other = 'other';
}
