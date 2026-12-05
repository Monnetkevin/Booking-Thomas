<?php

namespace App\Enums;

/** Événements du journal de sécurité (canal de logs « security »). */
enum SecurityEvent: string
{
    /** Mot de passe faux, compte inconnu ou désactivé. */
    case LoginFailed = 'login_failed';
    /** Trop d'essais : connexion ou code de double authentification bloqués un moment. */
    case LoginThrottled = 'login_throttled';
    /** Code de double authentification (ou mot de passe redemandé) faux. */
    case TwoFactorFailed = 'two_factor_failed';
    /** Double authentification réinitialisée par le super admin (ou en ligne de commande). */
    case TwoFactorReset = 'two_factor_reset';
}
