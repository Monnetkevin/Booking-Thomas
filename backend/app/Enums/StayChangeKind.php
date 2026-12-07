<?php

namespace App\Enums;

/** Ce qui change au planning du ménage : un séjour ajouté, annulé, déplacé, ou son heure de départ. */
enum StayChangeKind: string
{
    case Added = 'added';
    case Cancelled = 'cancelled';
    case Moved = 'moved';
    case DepartureTime = 'departure_time';
}
