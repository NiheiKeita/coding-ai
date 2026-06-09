<?php

namespace App\Enums;

enum MessageRole: string
{
    case User = 'user';
    case Hermes = 'hermes';
    case System = 'system';
}
