import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { Checkbox, TextArea, TextField } from '@/components/ui/Field'
import { ApiError } from '@/lib/api'
import { centsToInput, formatEuros } from '@/lib/money'
import { readRefundAmount } from '@/lib/refundAmount'
import type { BookingDetail, Refundable } from '../types'
import { useRefundBooking } from '../useAdminBookings'

/**
 * Remboursement par l'hôte, total ou partiel, pour n'importe quelle raison, sans toucher à la
 * réservation. Rendu sur la carte si elle a été débitée (au plus ce qui reste de son débit), ou
 * versé hors application au choix de l'hôte (carte refusée par la banque) ; proposé par défaut :
 * tout ce qui peut être rendu.
 */
export function RefundDialog({
  booking,
  refundable,
  onClose,
}: {
  booking: BookingDetail
  refundable: Refundable
  onClose: () => void
}) {
  const { t } = useTranslation()
  // Hors application d'emblée, sans choix, si la carte n'a plus rien à rendre (ou n'a pas été débitée).
  const [offline, setOffline] = useState(!refundable.card)
  const max = offline ? refundable.paid : (refundable.card ?? 0)
  const [amount, setAmount] = useState(centsToInput(max))
  const [message, setMessage] = useState('')
  const [notifyGuest, setNotifyGuest] = useState(booking.guest_email !== null)
  const [submitted, setSubmitted] = useState(false)
  // Clé du remboursement : gardée sans réponse (coupure, le serveur a pu rembourser), changée
  // quand le serveur répond une erreur (rien n'est enregistré ; Stripe garderait la sienne 24 h).
  const [key, setKey] = useState(() => crypto.randomUUID())
  const refund = useRefundBooking(booking.reference)
  // Jamais fermée pendant l'envoi (Échap compris) : une nouvelle fenêtre aurait une autre clé.
  const close = refund.isPending ? () => undefined : onClose
  const read = readRefundAmount(amount, max)
  // Le message n'existe que dans l'e-mail : sans e-mail, pas de message.
  const emailed = notifyGuest && booking.guest_email !== null
  const formId = 'remboursement-hote'

  const submit = (event: FormEvent) => {
    event.preventDefault()
    setSubmitted(true)
    if (read.error || read.cents === null) return
    refund.mutate(
      { amount: read.cents, message: emailed ? message.trim() || null : null, notify_guest: emailed, offline, key },
      {
        onSuccess: onClose,
        onError: (error) => {
          if (error instanceof ApiError) setKey(crypto.randomUUID())
        },
      },
    )
  }

  return (
    <Dialog
      open
      onClose={close}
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
          <p className="mt-1 text-sm text-muted">{t(offline ? 'admin.bookings.refund.offline' : 'admin.bookings.refund.card')}</p>
        </div>
        <TextField
          label={t('admin.bookings.refund.amount')}
          hint={t('admin.bookings.refund.amountHint', { max: formatEuros(max) })}
          suffix="€"
          inputMode="decimal"
          value={amount}
          onChange={(event) => setAmount(event.target.value)}
          error={submitted && read.error ? t(`admin.bookings.refund.errors.${read.error}`) : undefined}
          required
        />
        {!!refundable.card && (
          <Checkbox
            label={t('admin.bookings.refund.offlineChoice')}
            checked={offline}
            onChange={(event) => {
              setOffline(event.target.checked)
              setAmount(centsToInput(event.target.checked ? refundable.paid : refundable.card))
            }}
          />
        )}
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
