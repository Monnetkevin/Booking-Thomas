import { Badge } from '@/components/ui/Badge'
import { formatDateTime } from '@/lib/dates'
import type { ApplicationError } from '../types'

/** Une erreur : date, niveau, message, et pour une exception sa classe et l'endroit où elle a été levée. */
export function ApplicationErrorItem({ error }: { error: ApplicationError }) {
  return (
    <li className="px-5 py-4">
      <p className="flex flex-wrap items-center gap-2 text-sm text-muted">
        <Badge tone={error.level === 'ERROR' ? 'warning' : 'danger'}>{error.level}</Badge>
        {formatDateTime(error.occurred_at)}
      </p>
      <p className="mt-1 font-medium break-words">{error.message}</p>
      {(error.exception || error.location) && (
        <p className="mt-1 font-mono text-xs break-all text-muted">{[error.exception, error.location].filter(Boolean).join(' · ')}</p>
      )}
    </li>
  )
}
