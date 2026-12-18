import { useTranslation } from 'react-i18next'
import { PageHeader } from '@/admin/components/PageHeader'
import { ErrorState } from '@/components/feedback/ErrorState'
import { Alert } from '@/components/ui/Alert'
import { Card } from '@/components/ui/Card'
import { Spinner } from '@/components/ui/Spinner'
import { ApplicationErrorItem } from '../components/ApplicationErrorItem'
import { useApplicationErrors } from '../useApplicationErrors'

/** Erreurs récentes du serveur, la plus récente d'abord. Lecture seule. */
export function ApplicationErrorsPage() {
  const { t } = useTranslation()
  const errors = useApplicationErrors()

  return (
    <>
      <PageHeader title={t('admin.security.errors.title')} subtitle={t('admin.security.errors.subtitle')} />
      {errors.isPending ? (
        <Spinner label={t('common.loading')} />
      ) : errors.isError ? (
        <ErrorState onRetry={() => void errors.refetch()} />
      ) : errors.data.length === 0 ? (
        <Alert tone="info">{t('admin.security.errors.empty')}</Alert>
      ) : (
        <Card className="p-0">
          <ul className="divide-y divide-border">
            {errors.data.map((error, index) => (
              <ApplicationErrorItem key={`${error.occurred_at}-${index}`} error={error} />
            ))}
          </ul>
        </Card>
      )}
    </>
  )
}
