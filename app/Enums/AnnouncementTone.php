<?php

namespace App\Enums;

/** How an operator's announcement looks in the app: news, or something to act on. */
enum AnnouncementTone: string
{
    case Info = 'info';
    case Warning = 'warning';
}
