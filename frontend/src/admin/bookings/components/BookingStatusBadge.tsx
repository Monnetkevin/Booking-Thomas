import { useTranslation } from 'react-i18next'
import { Badge, type BadgeTone } from '@/components/ui/Badge'
import type { BookingStatus } from '../types'

const tones: Record<BookingStatus, BadgeTone> = {
  pending: 'warning',
  awaiting_approval: 'accent',
  confirmed: 'success',
  completed: 'neutral',
  cancelled: 'danger',
  expired: 'neutral',
  declined: 'neutral',
}

export function BookingStatusBadge({ status }: { status: BookingStatus }) {
  const { t } = useTranslation()
  return <Badge tone={tones[status]}>{t(`admin.bookings.statuses.${status}`)}</Badge>
}
