import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { Checkbox, TextField } from '@/components/ui/Field'
import { ApiError } from '@/lib/api'
import { centsToInput, formatEuros } from '@/lib/money'
import { readRefundAmount } from '@/lib/refundAmount'
import type { BookingPayment } from '../types'
import { useRefundDeposit } from '../useAdminBookings'

/** Remboursement d'un débit de la caution, sur la carte ou versé hors application, proposé en entier. */
export function DepositRefundDialog({ reference, charge, onClose }: { reference: string; charge: BookingPayment; onClose: () => void }) {
  const { t } = useTranslation()
  const max = charge.deposit_refundable
  const [amount, setAmount] = useState(centsToInput(max))
  const [offline, setOffline] = useState(false)
  const [submitted, setSubmitted] = useState(false)
  // Une fenêtre ouverte = un remboursement, comme RefundDialog.
  const [key] = useState(() => crypto.randomUUID())
  const refund = useRefundDeposit(reference)
  const close = refund.isPending ? () => undefined : onClose
  const read = readRefundAmount(amount, max)
  const formId = 'remboursement-caution'

  const submit = (event: FormEvent) => {
    event.preventDefault()
    setSubmitted(true)
    if (read.error || read.cents === null) return
    refund.mutate({ payment_id: charge.id, amount: read.cents, offline, key }, { onSuccess: onClose })
  }

  return (
    <Dialog
      open
      onClose={close}
      title={t('admin.bookings.deposit.refundTitle')}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={refund.isPending}>
            {t('admin.common.cancel')}
          </Button>
          <Button type="submit" form={formId} loading={refund.isPending}>
            {t('admin.bookings.deposit.refund')}
          </Button>
        </>
      }
    >
      <form id={formId} noValidate onSubmit={submit} className="space-y-4 text-[15px]">
        <p className="rounded-xl bg-sand px-4 py-3">{t(offline ? 'admin.bookings.refund.offline' : 'admin.bookings.deposit.refundIntro')}</p>
        <TextField
          label={t('admin.bookings.deposit.refundAmount')}
          hint={t('admin.bookings.deposit.refundAmountHint', { max: formatEuros(max) })}
          suffix="€"
          inputMode="decimal"
          value={amount}
          onChange={(event) => setAmount(event.target.value)}
          error={submitted && read.error ? t(`admin.bookings.deposit.errors.${read.error}`) : undefined}
          required
        />
        <Checkbox label={t('admin.bookings.refund.offlineChoice')} checked={offline} onChange={(event) => setOffline(event.target.checked)} />
        {refund.isError && <Alert tone="danger">{(refund.error instanceof ApiError && refund.error.serverMessage) || t('common.error')}</Alert>}
      </form>
    </Dialog>
  )
}
