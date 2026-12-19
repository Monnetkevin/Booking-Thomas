import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { Checkbox, TextArea, TextField } from '@/components/ui/Field'
import { ApiError } from '@/lib/api'
import { formatDateTime } from '@/lib/dates'
import { formatEuros } from '@/lib/money'
import { readRefundAmount } from '@/lib/refundAmount'
import { useChargeDeposit, useSendDepositLink } from '../useAdminBookings'

interface DepositChargeDialogProps {
  reference: string
  max: number
  /** Dernier message écrit au voyageur depuis la fiche, rappelé avant le débit. */
  lastMessageAt: string | null
  onClose: () => void
}

/**
 * Débit de la caution : montant (jamais prérempli : le coût réel du dégât) et motif obligatoires,
 * voyageur prévenu d'abord, comme le prévoient les conditions de vente. Refus de la banque (ou
 * confirmation 3D Secure demandée) : un lien de paiement du même montant peut être envoyé.
 */
export function DepositChargeDialog({ reference, max, lastMessageAt, onClose }: DepositChargeDialogProps) {
  const { t } = useTranslation()
  const [amount, setAmount] = useState('')
  const [reason, setReason] = useState('')
  const [guestInformed, setGuestInformed] = useState(false)
  const [submitted, setSubmitted] = useState(false)
  // Une fenêtre ouverte = un débit. Un débit resté sans réponse est retrouvé par le serveur.
  const [key] = useState(() => crypto.randomUUID())
  const charge = useChargeDeposit(reference)
  const link = useSendDepositLink(reference)
  const pending = charge.isPending || link.isPending
  const declined = charge.error instanceof ApiError && charge.error.code === 'deposit_declined'
  // Jamais fermée pendant l'envoi (Échap compris) : la réponse serait perdue pour l'hôte.
  const close = pending ? () => undefined : onClose
  const read = readRefundAmount(amount, max)
  const error = link.error ?? charge.error
  const formId = 'debit-caution'

  /** Saisie complète, ou null (erreurs affichées sous les champs). */
  const input = () => {
    setSubmitted(true)
    return read.error || read.cents === null || !reason.trim() || !guestInformed ? null : { amount: read.cents, reason: reason.trim(), key }
  }

  const sendLink = () => {
    const request = input()
    if (request) link.mutate(request, { onSuccess: onClose })
  }

  const submit = (event: FormEvent) => {
    event.preventDefault()
    const request = input()
    if (!request) return
    link.reset()
    charge.mutate(request, { onSuccess: onClose })
  }

  return (
    <Dialog
      open
      onClose={close}
      title={t('admin.bookings.deposit.chargeTitle', { reference })}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={pending}>
            {t('admin.common.cancel')}
          </Button>
          <Button type="submit" form={formId} variant="danger" loading={charge.isPending} disabled={link.isPending}>
            {t('admin.bookings.deposit.charge')}
          </Button>
        </>
      }
    >
      <form id={formId} noValidate onSubmit={submit} className="space-y-4 text-[15px]">
        <p className="rounded-xl bg-sand px-4 py-3">{t('admin.bookings.deposit.chargeIntro')}</p>
        <TextField
          label={t('admin.bookings.deposit.amount')}
          hint={t('admin.bookings.deposit.amountHint', { max: formatEuros(max) })}
          suffix="€"
          inputMode="decimal"
          value={amount}
          onChange={(event) => setAmount(event.target.value)}
          error={submitted && read.error ? t(`admin.bookings.deposit.errors.${read.error}`) : undefined}
          required
        />
        <TextArea
          label={t('admin.bookings.deposit.reason')}
          hint={t('admin.bookings.deposit.reasonHint')}
          rows={3}
          maxLength={1000}
          value={reason}
          onChange={(event) => setReason(event.target.value)}
          error={submitted && !reason.trim() ? t('admin.bookings.deposit.reasonRequired') : undefined}
          required
        />
        <div>
          <Checkbox label={t('admin.bookings.deposit.guestInformed')} checked={guestInformed} onChange={(event) => setGuestInformed(event.target.checked)} />
          <p className="mt-1 text-sm text-muted">
            {lastMessageAt ? t('admin.bookings.deposit.lastMessage', { date: formatDateTime(lastMessageAt) }) : t('admin.bookings.deposit.noMessage')}
          </p>
          {submitted && !guestInformed && <p className="mt-1 text-sm text-danger">{t('admin.bookings.deposit.guestInformedRequired')}</p>}
        </div>
        {error && <Alert tone="danger">{(error instanceof ApiError && error.serverMessage) || t('common.error')}</Alert>}
        {declined && (
          <div className="rounded-xl border border-line px-4 py-3">
            <p className="mb-3">{t('admin.bookings.deposit.linkIntro')}</p>
            <Button variant="secondary" loading={link.isPending} disabled={charge.isPending} onClick={sendLink}>
              {t('admin.bookings.deposit.sendLink')}
            </Button>
          </div>
        )}
      </form>
    </Dialog>
  )
}
