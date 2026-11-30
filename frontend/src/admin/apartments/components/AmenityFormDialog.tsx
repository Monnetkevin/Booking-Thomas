import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { TextField } from '@/components/ui/Field'
import type { AmenityInput } from '../types'

interface AmenityFormDialogProps {
  title: string
  initialValues: { fr: string; en: string }
  pending: boolean
  failed: boolean
  onSubmit: (input: AmenityInput) => void
  onClose: () => void
}

/** Création ou renommage d'un équipement : libellé français requis, anglais facultatif. */
export function AmenityFormDialog({ title, initialValues, pending, failed, onSubmit, onClose }: AmenityFormDialogProps) {
  const { t } = useTranslation()
  const [values, setValues] = useState(initialValues)
  const [missingFr, setMissingFr] = useState(false)
  const formId = 'equipement-formulaire'

  const submit = () => {
    const fr = values.fr.trim()
    if (fr === '') {
      setMissingFr(true)
      return
    }
    onSubmit({ label_fr: fr, label_en: values.en.trim() || null })
  }

  return (
    <Dialog
      open
      title={title}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            {t('admin.common.cancel')}
          </Button>
          <Button type="submit" form={formId} loading={pending}>
            {t('admin.common.save')}
          </Button>
        </>
      }
    >
      <form
        id={formId}
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault()
          submit()
        }}
      >
        {failed && <p className="text-sm text-danger">{t('admin.amenities.saveFailed')}</p>}
        <TextField
          label={t('admin.amenities.form.labelFr')}
          required
          maxLength={80}
          value={values.fr}
          error={missingFr ? t('admin.amenities.form.required') : undefined}
          onChange={(event) => {
            setValues((current) => ({ ...current, fr: event.target.value }))
            setMissingFr(false)
          }}
        />
        <TextField
          label={t('admin.amenities.form.labelEn')}
          hint={t('admin.amenities.form.labelEnHint')}
          maxLength={80}
          value={values.en}
          onChange={(event) => setValues((current) => ({ ...current, en: event.target.value }))}
        />
      </form>
    </Dialog>
  )
}
