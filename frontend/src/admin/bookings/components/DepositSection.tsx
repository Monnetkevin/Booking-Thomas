import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/Button'
import { Section } from '@/components/ui/Section'
import { formatDateTime, formatLongDate } from '@/lib/dates'
import { formatEuros } from '@/lib/money'
import type { BookingDeposit, BookingDetail, BookingPayment } from '../types'
import { DepositChargeDialog } from './DepositChargeDialog'
import { DepositRefundDialog } from './DepositRefundDialog'

/** Débit pas encore réussi : lien en attente ou expiré, ou réponse de Stripe perdue. */
function unsettledLabel(charge: BookingPayment): 'linkPending' | 'linkExpired' | 'uncertain' {
  if (charge.status !== 'pending') return 'linkExpired'
  return charge.deposit_link ? 'linkPending' : 'uncertain'
}

interface DepositSectionProps {
  booking: BookingDetail
  deposit: BookingDeposit
  /** Ouvre le message au voyageur avec le texte préparé pour la caution. */
  onWarnGuest: () => void
}

/** Caution de la réservation : ce qui est accepté, débité, jusqu'à quand débiter, et chaque débit ou lien de paiement avec son motif. */
export function DepositSection({ booking, deposit, onWarnGuest }: DepositSectionProps) {
  const { t } = useTranslation()
  const [charging, setCharging] = useState(false)
  const [refunding, setRefunding] = useState<BookingPayment | null>(null)
  const charges = booking.payments.filter((payment) => payment.type === 'deposit')
  const lines = [
    { label: t('admin.bookings.deposit.accepted'), amount: deposit.amount },
    ...(deposit.charged > 0
      ? [
          { label: t('admin.bookings.deposit.charged'), amount: deposit.charged },
          { label: t('admin.bookings.deposit.remaining'), amount: deposit.remaining },
        ]
      : []),
  ]

  return (
    <Section title={t('admin.bookings.deposit.title')}>
      <dl className="space-y-1.5 text-[15px]">
        {lines.map((line) => (
          <div key={line.label} className="flex justify-between gap-3">
            <dt>{line.label}</dt>
            <dd className="font-semibold tabular-nums">{formatEuros(line.amount)}</dd>
          </div>
        ))}
      </dl>
      {charges.length > 0 && (
        <ul className="mt-4 space-y-3 border-t border-border pt-3 text-sm">
          {charges.map((charge) => (
            <li key={charge.id}>
              <div className="flex justify-between gap-3">
                <span>{charge.created_at && formatDateTime(charge.created_at)}</span>
                <span className="tabular-nums">{formatEuros(charge.amount)}</span>
              </div>
              {charge.status !== 'succeeded' && <p className="font-semibold">{t(`admin.bookings.deposit.${unsettledLabel(charge)}`)}</p>}
              {charge.reason && <p className="mt-0.5 break-words whitespace-pre-line text-muted">{charge.reason}</p>}
              {charge.deposit_refundable > 0 && (
                <Button variant="secondary" className="mt-2 print:hidden" onClick={() => setRefunding(charge)}>
                  {t('admin.bookings.deposit.refund')}
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      <p className="mt-3 text-sm text-muted">{deposit.card_removed ? t('admin.bookings.deposit.cardRemoved') : t('admin.bookings.deposit.period', { deadline: formatLongDate(deposit.deadline) })}</p>
      {deposit.chargeable && (
        <div className="mt-3 flex flex-col gap-2.5 print:hidden [&>*]:w-full [&>*]:justify-center">
          {booking.guest_email && (
            <Button variant="secondary" onClick={onWarnGuest}>
              {t('admin.bookings.deposit.warnGuest')}
            </Button>
          )}
          <Button variant="danger" onClick={() => setCharging(true)}>
            {t('admin.bookings.deposit.charge')}
          </Button>
        </div>
      )}

      {charging && <DepositChargeDialog reference={booking.reference} max={deposit.remaining} lastMessageAt={booking.last_message_at} onClose={() => setCharging(false)} />}
      {refunding && <DepositRefundDialog reference={booking.reference} charge={refunding} onClose={() => setRefunding(null)} />}
    </Section>
  )
}
