import { useCallback, useLayoutEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ChevronLeftIcon, ChevronRightIcon, CloseIcon } from '@/components/icons'
import { cn } from '@/lib/cn'
import type { PublicPhoto } from '@/site/catalog/types'
import { isLoaded, stepIndex } from './photoViewer'
import { Picture } from './Picture'
import { useCenteredItem } from './useCenteredItem'
import { useSnapIndex } from './useSnapIndex'
import { useViewerKeys } from './useViewerKeys'

interface PhotoViewerProps {
  photos: PublicPhoto[]
  name: string
  /** Photo affichée ; null : visionneuse fermée. */
  index: number | null
  onIndexChange: (index: number) => void
  onClose: () => void
}

/**
 * Visionneuse plein écran des photos d'un logement : une photo à la fois, flèches et clavier,
 * glissement au doigt (défilement natif), vignettes sur grand écran. <dialog> natif : focus
 * gardé à l'intérieur, Échap pour fermer.
 */
export function PhotoViewer({ photos, name, index, onIndexChange, onClose }: PhotoViewerProps) {
  const { t } = useTranslation()
  const dialogRef = useRef<HTMLDialogElement>(null)
  const open = index !== null
  // Contenu monté seulement une fois la <dialog> ouverte : avant, la piste mesure 0 px et
  // ne peut pas être placée sur la photo demandée.
  const [shown, setShown] = useState(false)

  useLayoutEffect(() => {
    const dialog = dialogRef.current
    if (!dialog) return
    if (open && !dialog.open) dialog.showModal()
    if (!open && dialog.open) dialog.close()
    setShown(open)
  }, [open])

  return (
    <dialog
      ref={dialogRef}
      aria-label={t('detail.photosTitle', { name })}
      onClose={onClose}
      className="m-0 h-dvh max-h-none w-screen max-w-none bg-night p-0 text-white backdrop:bg-night"
    >
      {shown && index !== null && <ViewerContent photos={photos} name={name} index={index} onIndexChange={onIndexChange} onClose={onClose} />}
    </dialog>
  )
}

/** Contenu de la visionneuse ouverte (monté à l'ouverture : placement instantané sur la photo). */
function ViewerContent({ photos, name, index, onIndexChange, onClose }: PhotoViewerProps & { index: number }) {
  const { t } = useTranslation()
  const trackRef = useRef<HTMLDivElement>(null)
  const thumbsRef = useRef<HTMLUListElement>(null)
  const total = photos.length
  const several = total > 1

  const step = useCallback((delta: -1 | 1) => onIndexChange(stepIndex(index, delta, total)), [index, total, onIndexChange])
  useViewerKeys(true, step)
  useSnapIndex(trackRef, total, index, onIndexChange)
  useCenteredItem(thumbsRef, index)

  const current = photos[index]
  const arrow =
    'absolute top-1/2 z-10 hidden size-12 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-ink shadow-lg hover:bg-white disabled:opacity-0 sm:flex'

  return (
    <div className="flex h-full flex-col">
      <header className="flex items-center justify-between gap-4 px-4 py-3">
        <p className="truncate font-semibold">{name}</p>
        <div className="flex shrink-0 items-center gap-2">
          <p aria-live="polite" className="text-sm text-night-text tabular-nums">
            {t('detail.photoCounter', { current: index + 1, total })}
          </p>
          <button
            type="button"
            onClick={onClose}
            aria-label={t('common.close')}
            className="flex size-11 items-center justify-center rounded-full hover:bg-night-soft"
          >
            <CloseIcon />
          </button>
        </div>
      </header>

      <div className="relative min-h-0 flex-1">
        <div
          ref={trackRef}
          className="flex h-full snap-x snap-mandatory overflow-x-auto overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        >
          {photos.map((photo, i) => (
            <div
              key={photo.id}
              role="group"
              aria-roledescription={t('detail.photoSlide')}
              aria-label={t('detail.photoOf', { current: i + 1, total })}
              aria-hidden={i !== index || undefined}
              className="flex h-full w-full shrink-0 snap-center items-center justify-center px-0 sm:px-20"
            >
              {isLoaded(i, index) && (
                <Picture
                  photo={photo}
                  sizes="100vw"
                  eager={i === index}
                  fit="contain"
                  alt={photo.alt || `${name} (${i + 1}/${total})`}
                />
              )}
            </div>
          ))}
        </div>
        {several && (
          <>
            <button type="button" onClick={() => step(-1)} disabled={index === 0} aria-label={t('detail.previousPhoto')} className={cn(arrow, 'left-4')}>
              <ChevronLeftIcon />
            </button>
            <button
              type="button"
              onClick={() => step(1)}
              disabled={index === total - 1}
              aria-label={t('detail.nextPhoto')}
              className={cn(arrow, 'right-4')}
            >
              <ChevronRightIcon />
            </button>
          </>
        )}
      </div>

      <div className="px-4 pt-2 pb-4">
        <p className="min-h-6 text-center text-sm text-night-text">{current?.alt}</p>
        {several && (
          // w-fit + mx-auto plutôt que justify-center : avec 30 photos, la rangée qui déborde
          // reste atteignable dès la première vignette.
          <ul ref={thumbsRef} className="relative mx-auto mt-3 hidden w-fit max-w-full gap-2 overflow-x-auto py-1 sm:flex">
            {photos.map((photo, i) => (
              <li key={photo.id} className="shrink-0">
                <button
                  type="button"
                  onClick={() => onIndexChange(i)}
                  aria-label={t('detail.showPhoto', { current: i + 1 })}
                  aria-current={i === index || undefined}
                  className={cn(
                    'block h-14 w-20 overflow-hidden rounded-lg opacity-60 ring-white transition-opacity hover:opacity-100 motion-reduce:transition-none',
                    i === index && 'opacity-100 ring-2',
                  )}
                >
                  <Picture photo={photo} sizes="96px" alt="" />
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  )
}
