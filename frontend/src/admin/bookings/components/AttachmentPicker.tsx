import { useId, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { CloseIcon, UploadIcon } from '@/components/icons'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { ACCEPTED_ATTACHMENT_TYPES, addAttachments, MAX_ATTACHMENTS } from '../attachments'

interface AttachmentPickerProps {
  files: File[]
  onChange: (files: File[]) => void
  disabled: boolean
}

/** Pièces jointes d'un message : photos et PDF choisis, retirables, et ceux écartés signalés. */
export function AttachmentPicker({ files, onChange, disabled }: AttachmentPickerProps) {
  const { t } = useTranslation()
  const inputRef = useRef<HTMLInputElement>(null)
  const hintId = useId()
  const [ignored, setIgnored] = useState({ refused: 0, overLimit: 0 })

  const add = (list: FileList | null) => {
    const { files: kept, refused, overLimit } = addAttachments(files, Array.from(list ?? []))
    setIgnored({ refused, overLimit })
    onChange(kept)
  }

  return (
    <div className="space-y-2">
      {files.length > 0 && (
        <ul className="space-y-1">
          {files.map((file, index) => (
            <li key={`${file.name}-${index}`} className="flex items-center justify-between gap-3 rounded-xl bg-sand pl-4 text-sm">
              <span className="min-w-0 truncate">{file.name}</span>
              <button
                type="button"
                disabled={disabled}
                aria-label={t('admin.bookings.message.removeFile', { name: file.name })}
                onClick={() => onChange(files.filter((_, position) => position !== index))}
                className="flex size-11 shrink-0 items-center justify-center text-muted hover:text-ink disabled:opacity-60"
              >
                <CloseIcon width={18} height={18} />
              </button>
            </li>
          ))}
        </ul>
      )}
      <Button variant="secondary" disabled={disabled || files.length >= MAX_ATTACHMENTS} aria-describedby={hintId} onClick={() => inputRef.current?.click()}>
        <UploadIcon width={18} height={18} />
        {t('admin.bookings.message.addFiles')}
      </Button>
      <p id={hintId} className="text-sm text-muted">
        {t('admin.bookings.message.filesHint', { max: MAX_ATTACHMENTS })}
      </p>
      <input
        ref={inputRef}
        type="file"
        accept={ACCEPTED_ATTACHMENT_TYPES.join(',')}
        multiple
        hidden
        onChange={(event) => {
          add(event.target.files)
          event.target.value = ''
        }}
      />
      {(ignored.refused > 0 || ignored.overLimit > 0) && (
        <Alert tone="warning">
          {ignored.refused > 0 && <p>{t('admin.bookings.message.refused', { count: ignored.refused })}</p>}
          {ignored.overLimit > 0 && <p>{t('admin.bookings.message.overLimit', { count: ignored.overLimit, max: MAX_ATTACHMENTS })}</p>}
        </Alert>
      )}
    </div>
  )
}
