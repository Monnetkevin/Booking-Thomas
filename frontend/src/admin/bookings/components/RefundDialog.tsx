import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { Checkbox, TextArea, TextField } from '@/components/ui/Field'
import { ApiError } from '@/lib/api'
import { centsToInput, formatEuros } from '@/lib/money'
import { readRefundAmount } from '@/lib/refundAmount'
import type { BookingDetail } from '../types'
import { useRefundBooking } from '../useAdminBookings'

/**
 * Remboursement par l'hôte, total ou partiel, pour n'importe quelle raison, sans toucher à la
 * réservation. Au plus l'encaissé (proposé par défaut : remboursement total), rendu sur la carte
 * si elle a été débitée.
 */
export function RefundDialog({
  booking,
  refundable,
  onClose,
}: {
  booking: BookingDetail
  refundable: { paid: number; by_card: boolean }
  onClose: () => void
}) {
  const { t } = useTranslation()
  const [amount, setAmount] = useState(centsToInput(refundable.paid))
  const [message, setMessage] = useState('')
  const [notifyGuest, setNotifyGuest] = useState(booking.guest_email !== null)
  const [submitted, setSubmitted] = useState(false)
  const refund = useRefundBooking(booking.reference)
  const read = readRefundAmount(amount, refundable.paid)
  // Le message n'existe que dans l'e-mail : sans e-mail, pas de message.
  const emailed = notifyGuest && booking.guest_email !== null
  const formId = 'remboursement-hote'

  const submit = (event: FormEvent) => {
    event.preventDefault()
    setSubmitted(true)
    if (read.error || read.cents === null) return
    refund.mutate({ amount: read.cents, message: emailed ? message.trim() || null : null, notify_guest: emailed }, { onSuccess: onClose })
  }

  return (
    <Dialog
      open
      onClose={onClose}
      title={t('admin.bookings.refund.title', { reference: booking.reference })}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={refund.isPending}>
            {t('admin.common.cancel')}
          </Button>
          <Button type="submit" form={formId} loading={refund.isPending}>
            {t('admin.bookings.refund.confirm')}
          </Button>
        </>
      }
    >
      <form id={formId} noValidate onSubmit={submit} className="space-y-4 text-[15px]">
        <div className="rounded-xl bg-sand px-4 py-3">
          <p>{t('admin.bookings.refund.intro', { paid: formatEuros(refundable.paid) })}</p>
          <p className="mt-1 text-sm text-muted">{t(refundable.by_card ? 'admin.bookings.refund.card' : 'admin.bookings.refund.offline')}</p>
        </div>
        <TextField
          label={t('admin.bookings.refund.amount')}
          hint={t('admin.bookings.refund.amountHint', { max: formatEuros(refundable.paid) })}
          suffix="€"
          inputMode="decimal"
          value={amount}
          onChange={(event) => setAmount(event.target.value)}
          error={submitted && read.error ? t(`admin.bookings.refund.errors.${read.error}`) : undefined}
          required
        />
        {booking.guest_email && (
          <Checkbox label={t('admin.bookings.notifyGuest')} checked={notifyGuest} onChange={(event) => setNotifyGuest(event.target.checked)} />
        )}
        {emailed && (
          <TextArea
            label={t('admin.bookings.refund.message')}
            hint={t('admin.bookings.refund.messageHint')}
            rows={3}
            maxLength={2000}
            value={message}
            onChange={(event) => setMessage(event.target.value)}
          />
        )}
        {refund.isError && <Alert tone="danger">{(refund.error instanceof ApiError && refund.error.serverMessage) || t('common.error')}</Alert>}
      </form>
    </Dialog>
  )
}
