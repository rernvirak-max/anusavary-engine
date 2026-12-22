<?php

namespace App\Enums;

enum DateSource: string
{
    case Exif = 'exif';
    case Manual = 'manual';
    case None = 'none';
}
