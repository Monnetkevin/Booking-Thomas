import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/ConfirmDialog'
import { useLocale } from '@/i18n/useLocale'
import { ApiError } from '@/lib/api'
import { formatEuros } from '@/lib/money'
import type { BookingTracking, GuestRefund } from './types'
import { useGuestCancellation } from './useGuestCancellation'

/** Bouton « Annuler ma réservation » et sa confirmation, avec le remboursement calculé par le serveur. */
export function GuestCancellation({ booking, refund, signature }: { booking: BookingTracking; refund: GuestRefund; signature: string }) {
  const { t } = useTranslation()
  const { intlLocale } = useLocale()
  const [open, setOpen] = useState(false)
  const cancel = useGuestCancellation(booking.reference, refund, signature)
  const money = (cents: number) => formatEuros(cents, intlLocale)
  const close = () => {
    setOpen(false)
    cancel.reset()
  }

  return (
    <>
      <Button variant="secondary" className="self-start" onClick={() => setOpen(true)}>
        {t('tracking.cancel.button')}
      </Button>
      <ConfirmDialog
        open={open}
        title={t('tracking.cancel.title')}
        confirmLabel={t('tracking.cancel.confirm')}
        cancelLabel={t('tracking.cancel.keep')}
        tone="danger"
        pending={cancel.isPending}
        onConfirm={() => cancel.mutate(undefined, { onSuccess: () => setOpen(false) })}
        onCancel={close}
      >
        <div className="space-y-4">
          <dl className="space-y-1 text-ink">
            <div className="flex justify-between gap-4">
              <dt>{t('tracking.cancel.paid')}</dt>
              <dd className="tabular-nums">{money(refund.paid)}</dd>
            </div>
            <div className="flex justify-between gap-4 font-semibold">
              <dt>{t('tracking.cancel.refund')}</dt>
              <dd className="tabular-nums">{money(refund.amount)}</dd>
            </div>
          </dl>
          <p>{t('tracking.cancel.rule', { count: refund.days_before_arrival, percent: refund.percent })}</p>
          <p>{t('tracking.cancel.final')}</p>
          {cancel.isError && <Alert tone="danger">{(cancel.error instanceof ApiError && cancel.error.serverMessage) || t('common.error')}</Alert>}
        </div>
      </ConfirmDialog>
    </>
  )
}
