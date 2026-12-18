<?php

namespace App\Rules;

/**
 * Nom de personne saisi (voyageur, contact, avis, compte) : ni caractère de contrôle, ni
 * chevron, ni caractère invisible qui change l'affichage (espace de largeur nulle, marques et
 * inversions de sens, BOM), car il est repris dans les e-mails, les PDF et le back-office.
 * Les liants invisibles des écritures persane ou indiennes et des emojis (U+200C, U+200D) et
 * le tiret conditionnel restent permis.
 */
final class PersonName
{
    public const RULE = 'not_regex:/[\p{Cc}<>\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]/u';
}
