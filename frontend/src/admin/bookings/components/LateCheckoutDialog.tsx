import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { TextField } from '@/components/ui/Field'
import { ApiError } from '@/lib/api'
import { checkOutTimeToSave, effectiveCheckOutTime } from '../checkOutTime'
import type { BookingDetail } from '../types'
import { useUpdateBooking } from '../useAdminBookings'

interface LateCheckoutDialogProps {
  booking: BookingDetail
  onClose: () => void
}

/**
 * Départ tardif convenu avec le voyageur : nouvelle heure de départ, ou retour à celle du
 * logement. Le serveur prévient le ménage ; à monter seulement quand la modale s'ouvre (heure
 * de départ relue à chaque ouverture).
 */
export function LateCheckoutDialog({ booking, onClose }: LateCheckoutDialogProps) {
  const { t } = useTranslation()
  const update = useUpdateBooking(booking.reference)
  const [time, setTime] = useState(effectiveCheckOutTime(booking))
  const error = update.error instanceof ApiError ? update.error.fieldErrors.check_out_time?.[0] : undefined
  const save = (value: string) => update.mutate({ check_out_time: checkOutTimeToSave(value, booking.apartment_check_out_time) }, { onSuccess: onClose })

  return (
    <Dialog
      open
      onClose={onClose}
      title={t('admin.bookings.lateCheckout.title')}
      footer={
        <>
          {booking.check_out_time && (
            <Button variant="ghost" onClick={() => save('')} disabled={update.isPending} className="mr-auto">
              {t('admin.bookings.lateCheckout.reset', { time: booking.apartment_check_out_time })}
            </Button>
          )}
          <Button variant="secondary" onClick={onClose} disabled={update.isPending}>
            {t('admin.common.cancel')}
          </Button>
          <Button loading={update.isPending} disabled={!time} onClick={() => save(time)}>
            {t('admin.common.save')}
          </Button>
        </>
      }
    >
      <div className="space-y-4 text-[15px]">
        <p>{t('admin.bookings.lateCheckout.text')}</p>
        <TextField
          label={t('admin.bookings.lateCheckout.time')}
          hint={t('admin.bookings.lateCheckout.hint', { time: booking.apartment_check_out_time })}
          type="time"
          required
          value={time}
          error={error}
          onChange={(event) => setTime(event.target.value)}
        />
        {update.isError && !error && <Alert tone="danger">{(update.error instanceof ApiError && update.error.serverMessage) || t('common.error')}</Alert>}
      </div>
    </Dialog>
  )
}
