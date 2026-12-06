<?php

namespace App\Enums;

enum AllocationStatus: string
{
    case Reserved = 'reserved';
    case Issued = 'issued';
    case Released = 'released';
    case Reversed = 'reversed';
}
