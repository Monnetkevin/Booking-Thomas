import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { Section } from '@/components/ui/Section'
import { ApiError } from '@/lib/api'
import { formatDateTime } from '@/lib/dates'
import { formatEuros } from '@/lib/money'
import type { BookingDetail } from '../types'
import { useApproveBooking, useDeclineBooking } from '../useAdminBookings'

/**
 * Décision de l'hôte sur une réservation payée (carte autorisée) : valider débite la carte et
 * envoie la confirmation ; refuser (après confirmation) annule l'autorisation et libère les nuits.
 * À n'afficher que pour une réservation à valider.
 */
export function ApprovalSection({ booking }: { booking: BookingDetail }) {
  const { t } = useTranslation()
  const approve = useApproveBooking(booking.reference)
  const decline = useDeclineBooking(booking.reference)
  const [confirming, setConfirming] = useState(false)
  const busy = approve.isPending || decline.isPending
  const failure = approve.error ?? decline.error

  return (
    <Section title={t('admin.bookings.approval.title')} className="mb-6 print:hidden">
      <div className="space-y-4">
        <p className="text-[15px]">
          {t('admin.bookings.approval.text', {
            amount: formatEuros(booking.total_amount),
            deadline: booking.approval_deadline ? formatDateTime(booking.approval_deadline) : '',
          })}
        </p>
        {failure && <Alert tone="danger">{(failure instanceof ApiError && failure.serverMessage) || t('common.error')}</Alert>}
        <div className="flex flex-wrap gap-2.5">
          <Button loading={approve.isPending} disabled={busy} onClick={() => approve.mutate()}>
            {t('admin.bookings.approval.approve')}
          </Button>
          <Button variant="danger" disabled={busy} onClick={() => setConfirming(true)}>
            {t('admin.bookings.approval.decline')}
          </Button>
        </div>
      </div>
      <Dialog
        open={confirming}
        onClose={() => setConfirming(false)}
        title={t('admin.bookings.approval.declineTitle')}
        footer={
          <>
            <Button variant="secondary" onClick={() => setConfirming(false)} disabled={decline.isPending}>
              {t('admin.common.cancel')}
            </Button>
            <Button variant="danger" loading={decline.isPending} onClick={() => decline.mutate(undefined, { onSettled: () => setConfirming(false) })}>
              {t('admin.bookings.approval.declineConfirm')}
            </Button>
          </>
        }
      >
        <p className="text-[15px]">{t('admin.bookings.approval.declineText', { guest: booking.guest_name })}</p>
      </Dialog>
    </Section>
  )
}
