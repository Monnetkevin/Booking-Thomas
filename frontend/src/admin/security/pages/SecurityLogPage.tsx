import { useTranslation } from 'react-i18next'
import { PageHeader } from '@/admin/components/PageHeader'
import { ErrorState } from '@/components/feedback/ErrorState'
import { Alert } from '@/components/ui/Alert'
import { Card } from '@/components/ui/Card'
import { Spinner } from '@/components/ui/Spinner'
import { SecurityLogItem } from '../components/SecurityLogItem'
import { useSecurityLog } from '../useSecurityLog'

/** Journal de sécurité, l'événement le plus récent d'abord. Lecture seule. */
export function SecurityLogPage() {
  const { t } = useTranslation()
  const log = useSecurityLog()

  return (
    <>
      <PageHeader title={t('admin.security.log.title')} subtitle={t('admin.security.log.subtitle')} />
      {log.isPending ? (
        <Spinner label={t('common.loading')} />
      ) : log.isError ? (
        <ErrorState onRetry={() => void log.refetch()} />
      ) : log.data.length === 0 ? (
        <Alert tone="info">{t('admin.security.log.empty')}</Alert>
      ) : (
        <Card className="p-0">
          <ul className="divide-y divide-border">
            {log.data.map((entry, index) => (
              <SecurityLogItem key={`${entry.occurred_at}-${index}`} entry={entry} />
            ))}
          </ul>
        </Card>
      )}
    </>
  )
}
