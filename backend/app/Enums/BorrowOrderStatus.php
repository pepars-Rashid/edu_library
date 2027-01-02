<?php

namespace App\Enums;

enum BorrowOrderStatus: int
{
    case Preparing = 1;
    case Sending = 2;
    case Received = 3;
    case Completed = 4;
}
