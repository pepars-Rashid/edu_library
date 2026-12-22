<?php

namespace App\Enums;

enum BorrowingItemStatus: int
{
    
    case Reserved = 1;
    case Cancelled = 2;
}