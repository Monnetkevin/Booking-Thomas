<?php

namespace App\Rules;

/**
 * Nom de personne saisi (voyageur, contact, avis, compte) : ni caractère de contrôle, ni
 * caractère invisible de mise en forme (inversion de sens, largeur nulle), ni chevron, car il
 * est repris dans les e-mails, les PDF et le back-office.
 */
final class PersonName
{
    public const RULE = 'not_regex:/[\p{Cc}\p{Cf}<>]/u';
}
