<?php

namespace App\Enums;

enum AlbumPermission: string
{
    case View = 'view';
    case Contribute = 'contribute';
}
