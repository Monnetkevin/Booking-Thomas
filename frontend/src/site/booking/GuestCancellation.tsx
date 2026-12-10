import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { useLocale } from '@/i18n/useLocale'
import { ApiError } from '@/lib/api'
import { formatEuros } from '@/lib/money'
import type { BookingTracking, GuestRefund } from './types'
import { useGuestCancellation } from './useGuestCancellation'

/** Bouton « Annuler ma réservation » et sa confirmation, avec le remboursement calculé par le serveur. */
export function GuestCancellation({ booking, refund, signature }: { booking: BookingTracking; refund: GuestRefund; signature: string }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [open, setOpen] = useState(false)
  const cancel = useGuestCancellation(booking, signature)
  const money = (cents: number) => formatEuros(cents, locale === 'fr' ? 'fr-FR' : 'en-GB')
  const close = () => {
    setOpen(false)
    cancel.reset()
  }

  return (
    <>
      <Button variant="secondary" className="self-start" onClick={() => setOpen(true)}>
        {t('tracking.cancel.button')}
      </Button>
      <Dialog
        open={open}
        onClose={close}
        title={t('tracking.cancel.title')}
        footer={
          <>
            <Button variant="secondary" onClick={close} disabled={cancel.isPending}>
              {t('tracking.cancel.keep')}
            </Button>
            <Button variant="danger" loading={cancel.isPending} onClick={() => cancel.mutate(undefined, { onSuccess: () => setOpen(false) })}>
              {t('tracking.cancel.confirm')}
            </Button>
          </>
        }
      >
        <div className="space-y-4 text-[15px]">
          <dl className="space-y-1">
            <div className="flex justify-between gap-4">
              <dt>{t('tracking.cancel.paid')}</dt>
              <dd className="tabular-nums">{money(refund.paid)}</dd>
            </div>
            <div className="flex justify-between gap-4 font-semibold">
              <dt>{t('tracking.cancel.refund')}</dt>
              <dd className="tabular-nums">{money(refund.amount)}</dd>
            </div>
          </dl>
          <p className="text-muted">{t('tracking.cancel.rule', { count: refund.days_before_arrival, percent: refund.percent })}</p>
          <p className="text-muted">{t('tracking.cancel.final')}</p>
          {cancel.isError && <Alert tone="danger">{(cancel.error instanceof ApiError && cancel.error.serverMessage) || t('common.error')}</Alert>}
        </div>
      </Dialog>
    </>
  )
}
