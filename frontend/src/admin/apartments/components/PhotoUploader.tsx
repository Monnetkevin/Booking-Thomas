import { useId, useRef, useState, type DragEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { UploadIcon } from '@/components/icons'
import { Alert } from '@/components/ui/Alert'
import { cn } from '@/lib/cn'
import { ACCEPTED_PHOTO_TYPES, MAX_PHOTOS_PER_UPLOAD, selectPhotos, type PhotoSelection } from '../photoSelection'

/** Zone de dépôt + sélecteur de fichiers. N'envoie que les images acceptées et dit lesquelles sont écartées. */
export function PhotoUploader({ onFiles, disabled }: { onFiles: (files: File[]) => void; disabled: boolean }) {
  const { t } = useTranslation()
  const inputRef = useRef<HTMLInputElement>(null)
  const hintId = useId()
  const [over, setOver] = useState(false)
  const [ignored, setIgnored] = useState<Omit<PhotoSelection, 'accepted'> | null>(null)

  const send = (list: FileList | null) => {
    const { accepted, wrongFormat, overLimit } = selectPhotos(Array.from(list ?? []))
    setIgnored(wrongFormat > 0 || overLimit > 0 ? { wrongFormat, overLimit } : null)
    if (accepted.length > 0) onFiles(accepted)
  }

  const handleDrop = (event: DragEvent<HTMLDivElement>) => {
    event.preventDefault()
    setOver(false)
    // Une photo de la grille déplacée ici n'est pas un fichier : on l'ignore.
    if (!disabled && event.dataTransfer.files.length > 0) send(event.dataTransfer.files)
  }

  return (
    <div className="space-y-3">
      <div
        onDragOver={(event) => {
          if (event.dataTransfer.types.includes('Files')) {
            event.preventDefault()
            setOver(true)
          }
        }}
        onDragLeave={() => setOver(false)}
        onDrop={handleDrop}
        className={cn(
          'flex flex-col items-center justify-center gap-2 rounded-[var(--radius-card)] border-2 border-dashed px-4 py-6 text-center',
          over ? 'border-accent bg-accent-soft' : 'border-field bg-sand',
        )}
      >
        <UploadIcon className="text-muted" />
        <p className="text-[15px]">
          {t('admin.apartments.photos.drop')}{' '}
          <button
            type="button"
            disabled={disabled}
            onClick={() => inputRef.current?.click()}
            aria-describedby={hintId}
            className="min-h-11 font-semibold text-accent underline underline-offset-4 hover:text-accent-strong disabled:opacity-60"
          >
            {t('admin.apartments.photos.choose')}
          </button>
        </p>
        <p id={hintId} className="text-sm text-muted">
          {t('admin.apartments.photos.formats')}
        </p>
        <input
          ref={inputRef}
          type="file"
          accept={ACCEPTED_PHOTO_TYPES.join(',')}
          multiple
          hidden
          onChange={(event) => {
            send(event.target.files)
            event.target.value = ''
          }}
        />
      </div>
      {ignored && (
        <Alert tone="warning">
          {ignored.wrongFormat > 0 && <p>{t('admin.apartments.photos.ignoredFormat', { count: ignored.wrongFormat })}</p>}
          {ignored.overLimit > 0 && (
            <p>{t('admin.apartments.photos.ignoredOverLimit', { count: ignored.overLimit, max: MAX_PHOTOS_PER_UPLOAD })}</p>
          )}
        </Alert>
      )}
    </div>
  )
}
