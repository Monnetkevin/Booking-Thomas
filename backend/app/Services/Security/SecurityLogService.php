<?php

namespace App\Services\Security;

use App\Enums\SecurityEvent;
use App\Repositories\Contracts\SecurityLogRepositoryInterface;
use App\Services\Audit\AuditActor;
use App\Support\SecurityLogEntry;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;

/**
 * Journal de sécurité : échecs et blocages de connexion, codes de double authentification
 * faux, réinitialisations. Adresse IP et navigateur lus dans la requête en cours (rien hors
 * requête). Lu par le super admin.
 */
class SecurityLogService
{
    /** Entrées affichées au plus. */
    public const LIMIT = 200;

    /** Jours de fichiers lus (le canal en garde 90). */
    public const DAYS = 30;

    /** Un blocage n'est noté qu'une fois par adresse IP dans ce délai (secondes). */
    public const THROTTLED_ONCE_PER_SECONDS = 900;

    public function __construct(
        private readonly SecurityLogRepositoryInterface $entries,
        private readonly AuditActor $actor,
        private readonly Cache $cache,
    ) {}

    /**
     * Adresse e-mail saisie ou du compte concerné, longueurs bornées (une ligne énorme ne doit
     * pas masquer les autres). Une réinitialisation est faite par le super admin, pas par le
     * compte : ni son adresse IP ni son navigateur ne sont notés à côté de l'e-mail du compte.
     * Un blocage n'est noté qu'une fois par quart d'heure et par adresse IP, quel que soit l'e-mail
     * essayé : des milliers de requêtes bloquées ne doivent pas repousser les échecs qui les
     * précèdent hors de la page (les codes 2FA faux restent notés un par un).
     */
    public function record(SecurityEvent $event, ?string $email): void
    {
        $fromAccount = $event !== SecurityEvent::TwoFactorReset;
        $userAgent = $fromAccount ? $this->actor->userAgent() : null;
        if ($event === SecurityEvent::LoginThrottled
            && ! $this->cache->add('journal-blocage|'.$this->actor->ip(), true, self::THROTTLED_ONCE_PER_SECONDS)) {
            return;
        }

        $this->entries->write(
            $event,
            $email === null ? null : Str::limit($email, 255, ''),
            $fromAccount ? $this->actor->ip() : null,
            $userAgent === null ? null : Str::limit($userAgent, 250, ''),
        );
    }

    /**
     * @return list<SecurityLogEntry>
     */
    public function recent(): array
    {
        return $this->entries->latest(self::LIMIT, self::DAYS);
    }
}
