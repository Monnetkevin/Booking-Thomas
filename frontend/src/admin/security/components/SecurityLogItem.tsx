import { useTranslation } from 'react-i18next'
import { Badge } from '@/components/ui/Badge'
import { formatDateTime } from '@/lib/dates'
import type { SecurityLogEntry } from '../types'

/** Un événement : date, nature, adresse e-mail, adresse IP et navigateur. */
export function SecurityLogItem({ entry }: { entry: SecurityLogEntry }) {
  const { t } = useTranslation()

  return (
    <li className="px-5 py-4">
      <p className="flex flex-wrap items-center gap-2 text-sm text-muted">
        <Badge tone={entry.event === 'two_factor_reset' ? 'neutral' : 'warning'}>{t(`admin.security.log.events.${entry.event}`)}</Badge>
        {formatDateTime(entry.occurred_at)}
      </p>
      <p className="mt-1 font-medium break-words">{entry.email ?? t('admin.security.log.noEmail')}</p>
      <p className="mt-1 text-sm break-all text-muted">{[entry.ip, entry.device].filter(Boolean).join(' · ')}</p>
    </li>
  )
}
