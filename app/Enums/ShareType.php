<?php

namespace App\Enums;

enum ShareType: string
{
    case Text = 'text';
    case File = 'file';
    case Image = 'image';
}
