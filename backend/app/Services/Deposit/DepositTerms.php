<?php

namespace App\Services\Deposit;

use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Caution demandée pour un séjour réservé sur le site (réglage de l'hôte, le même pour tous
 * les logements) : rien n'est débité ni bloqué, c'est le plafond de ce que l'hôte pourra
 * débiter en cas de dégât. Copiée dans chaque réservation à sa création, avec l'accord du voyageur.
 */
class DepositTerms
{
    /** Jours après le départ pendant lesquels l'hôte peut débiter (décision du 18 déc. 2026). */
    public const CLAIM_DAYS = 7;

    public function __construct(private readonly SettingRepositoryInterface $settings) {}

    /** Montant en centimes ; 0 : pas de caution. */
    public function amount(): int
    {
        return (int) $this->settings->get('booking.deposit_amount', 0);
    }

    /**
     * Caution annoncée sur la fiche d'un logement et avant le paiement ; null : pas de caution.
     *
     * @return array{amount: int, claim_days: int}|null
     */
    public function published(): ?array
    {
        $amount = $this->amount();

        return $amount > 0 ? ['amount' => $amount, 'claim_days' => self::CLAIM_DAYS] : null;
    }

    /**
     * Caution à figer dans la réservation, avec la date de l'accord. Le montant accepté est celui
     * que le voyageur a vu : s'il a changé entre-temps, son accord est redemandé.
     *
     * @param  int|null  $accepted  montant accepté par le voyageur ; null : case non cochée
     * @return array{deposit_amount: int, deposit_accepted_at: \DateTimeInterface|null}
     *
     * @throws ValidationException
     */
    public function accept(?int $accepted): array
    {
        $amount = $this->amount();
        if ($amount === 0) {
            return ['deposit_amount' => 0, 'deposit_accepted_at' => null];
        }
        if ($accepted !== $amount) {
            throw ValidationException::withMessages(['accepted_deposit' => $accepted === null
                ? __('deposit.errors.not_accepted')
                : __('deposit.errors.changed', ['amount' => Money::format($amount, app()->getLocale())])]);
        }

        return ['deposit_amount' => $amount, 'deposit_accepted_at' => now()];
    }

    /** Rappel de la caution d'une réservation (page de paiement, e-mail, PDF) ; null : pas de caution. */
    public static function notice(int $amount, string $locale): ?string
    {
        return $amount > 0
            ? __('deposit.notice', ['amount' => Money::format($amount, $locale), 'days' => self::CLAIM_DAYS], $locale)
            : null;
    }
}
