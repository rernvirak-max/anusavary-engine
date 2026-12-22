<?php

namespace App\Enums;

enum Visibility: string
{
    case Private = 'private';
    case Shared = 'shared';
    case Family = 'family';
}
