<?php

namespace App\Enums;

enum BorrowOrderStatus: int
{
    case Preparing = 1;
    case Received = 2;
    case Completed = 3;
    case Cancelled = 4;
}