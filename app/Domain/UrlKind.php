<?php

declare(strict_types=1);

namespace App\Domain;

enum UrlKind: string
{
    case Cdn = 'cdn';
    case Presigned = 'presigned';
}
