import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { PageHeader } from '@/admin/components/PageHeader'
import { ErrorState } from '@/components/feedback/ErrorState'
import { ApiError } from '@/lib/api'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { ConfirmDialog } from '@/components/ui/ConfirmDialog'
import { Section } from '@/components/ui/Section'
import { Spinner } from '@/components/ui/Spinner'
import { AmenityCatalogTable } from '../components/AmenityCatalogTable'
import { AmenityFormDialog } from '../components/AmenityFormDialog'
import type { Amenity } from '../types'
import { useAmenityCatalog, useDeleteAmenity, useSaveAmenity } from '../useApartments'

/** Catalogue des équipements que l'hôte coche ensuite sur chaque logement. */
export function AmenitiesPage() {
  const { t } = useTranslation()
  const catalog = useAmenityCatalog()
  const save = useSaveAmenity()
  const remove = useDeleteAmenity()
  // null : fermé ; « new » : nouvel équipement ; sinon l'équipement renommé.
  const [editing, setEditing] = useState<Amenity | 'new' | null>(null)
  const [deleting, setDeleting] = useState<Amenity | null>(null)

  const closeForm = () => {
    setEditing(null)
    save.reset()
  }
  // Refus « coché sur N logements » (code stable de l'API), sinon échec générique.
  const deleteError =
    remove.error instanceof ApiError && remove.error.code === 'amenity_in_use'
      ? t('admin.amenities.inUse', { count: Number(remove.error.details.apartments ?? 0) })
      : t('admin.amenities.deleteFailed')
  const closeDelete = () => {
    setDeleting(null)
    remove.reset()
  }

  return (
    <>
      <PageHeader
        title={t('admin.amenities.title')}
        subtitle={t('admin.amenities.subtitle')}
        actions={<Button onClick={() => setEditing('new')}>{t('admin.amenities.new')}</Button>}
      />
      {catalog.isPending ? (
        <Spinner label={t('common.loading')} />
      ) : catalog.isError ? (
        <ErrorState onRetry={() => void catalog.refetch()} />
      ) : (
        <Section title={t('admin.amenities.catalog')} description={t('admin.amenities.catalogHint')}>
          {catalog.data.length === 0 ? (
            <Alert tone="info">{t('admin.amenities.empty')}</Alert>
          ) : (
            <AmenityCatalogTable amenities={catalog.data} onEdit={setEditing} onDelete={setDeleting} />
          )}
        </Section>
      )}
      {editing !== null && (
        <AmenityFormDialog
          title={t(editing === 'new' ? 'admin.amenities.new' : 'admin.amenities.edit')}
          initialValues={editing === 'new' ? { fr: '', en: '' } : { fr: editing.label.fr, en: editing.label.en ?? '' }}
          pending={save.isPending}
          failed={save.isError}
          onSubmit={(input) => save.mutate({ id: editing === 'new' ? null : editing.id, input }, { onSuccess: closeForm })}
          onClose={closeForm}
        />
      )}
      <ConfirmDialog
        open={deleting !== null}
        title={t('admin.amenities.deleteTitle')}
        confirmLabel={t('admin.common.delete')}
        cancelLabel={t('admin.common.cancel')}
        tone="danger"
        pending={remove.isPending}
        onCancel={closeDelete}
        onConfirm={() => deleting && remove.mutate(deleting.id, { onSuccess: closeDelete })}
      >
        <p>{t('admin.amenities.deleteText', { label: deleting?.label.fr ?? '' })}</p>
        {remove.isError && <p className="mt-2 text-sm text-danger">{deleteError}</p>}
      </ConfirmDialog>
    </>
  )
}
