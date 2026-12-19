import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { Dialog } from '@/components/ui/Dialog'
import { TextArea, TextField } from '@/components/ui/Field'
import { ApiError } from '@/lib/api'
import { hasPlaceholder, type MessageDraft } from '../guestMessage'
import { useMessageGuest } from '../useAdminBookings'
import { AttachmentPicker } from './AttachmentPicker'

interface GuestMessageDialogProps {
  reference: string
  guestName: string
  /** Texte préparé, à compléter (caution) ; vide sinon. */
  draft?: MessageDraft
  onSent: () => void
  onClose: () => void
}

/** Message au voyageur, avec photos ou PDF ; l'hôte en reçoit une copie. */
export function GuestMessageDialog({ reference, guestName, draft, onSent, onClose }: GuestMessageDialogProps) {
  const { t } = useTranslation()
  const [subject, setSubject] = useState(draft?.subject ?? '')
  const [text, setText] = useState(draft?.text ?? '')
  const [files, setFiles] = useState<File[]>([])
  const [submitted, setSubmitted] = useState(false)
  const message = useMessageGuest(reference)
  const formId = 'message-voyageur'
  const subjectError = subject.trim() ? undefined : t('admin.bookings.message.subjectRequired')
  const textError = !text.trim() ? t('admin.bookings.message.textRequired') : hasPlaceholder(text) ? t('admin.bookings.message.placeholderLeft') : undefined

  const submit = (event: FormEvent) => {
    event.preventDefault()
    setSubmitted(true)
    if (subjectError || textError || message.isPending) return
    message.mutate({ subject: subject.trim(), text: text.trim(), files }, { onSuccess: onSent })
  }

  return (
    <Dialog
      open
      size="lg"
      // Jamais fermée pendant l'envoi (Échap compris) : la réponse serait perdue pour l'hôte.
      onClose={message.isPending ? () => undefined : onClose}
      title={t('admin.bookings.message.title', { name: guestName })}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={message.isPending}>
            {t('admin.common.cancel')}
          </Button>
          <Button type="submit" form={formId} loading={message.isPending}>
            {t('admin.bookings.message.send')}
          </Button>
        </>
      }
    >
      <form id={formId} noValidate onSubmit={submit} className="space-y-4 text-[15px]">
        <p className="rounded-xl bg-sand px-4 py-3">{t('admin.bookings.message.intro')}</p>
        <TextField
          label={t('admin.bookings.message.subject')}
          maxLength={150}
          value={subject}
          onChange={(event) => setSubject(event.target.value)}
          error={submitted ? subjectError : undefined}
          required
        />
        <TextArea
          label={t('admin.bookings.message.text')}
          rows={9}
          maxLength={5000}
          value={text}
          onChange={(event) => setText(event.target.value)}
          error={submitted ? textError : undefined}
          required
        />
        <AttachmentPicker files={files} onChange={setFiles} disabled={message.isPending} />
        {message.error && <Alert tone="danger">{(message.error instanceof ApiError && message.error.serverMessage) || t('common.error')}</Alert>}
      </form>
    </Dialog>
  )
}
