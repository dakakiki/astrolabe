<?php

namespace App\Enums;

/**
 * The paid plans (docs/spec/07, "Raspored funkcija po paketima"). The value is the
 * plan's "unique name" in Freemius. Studio comes with teams.
 */
enum Plan: string
{
    case Solo = 'solo';
    case Professional = 'professional';
}
