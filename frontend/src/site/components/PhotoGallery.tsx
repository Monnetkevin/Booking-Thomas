import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import type { PublicPhoto } from '@/site/catalog/types'
import { PhotoViewer } from './PhotoViewer'
import { Picture } from './Picture'

const tile = 'block h-full w-full overflow-hidden transition-opacity hover:opacity-90 motion-reduce:transition-none'

/**
 * Mosaïque de 5 photos (une seule sur téléphone) ; un clic sur une photo l'ouvre dans la
 * visionneuse, « Voir les N photos » l'ouvre sur la première.
 */
export function PhotoGallery({ photos, name }: { photos: PublicPhoto[]; name: string }) {
  const { t } = useTranslation()
  const [viewerIndex, setViewerIndex] = useState<number | null>(null)
  // Bouton qui a ouvert la visionneuse : il reprend le focus à la fermeture.
  const opener = useRef<HTMLButtonElement | null>(null)

  if (photos.length === 0) return <div className="aspect-[16/9] rounded-[28px] bg-cream" />

  const [main, ...others] = photos
  const tiles = others.slice(0, 4)

  const open = (index: number) => (event: { currentTarget: HTMLButtonElement }) => {
    opener.current = event.currentTarget
    setViewerIndex(index)
  }
  const close = () => {
    setViewerIndex(null)
    opener.current?.focus()
  }

  return (
    <section aria-label={t('detail.photosTitle', { name })} className="relative">
      <div className="grid gap-3 overflow-hidden rounded-[28px] sm:h-[432px] sm:grid-cols-[2fr_1fr_1fr] sm:grid-rows-2">
        <div className="aspect-[4/3] overflow-hidden sm:row-span-2 sm:aspect-auto">
          {main && (
            <button type="button" onClick={open(0)} aria-label={t('detail.openPhoto', { current: 1 })} className={tile}>
              <Picture photo={main} sizes="(min-width: 640px) 600px, 100vw" priority alt={main.alt || name} />
            </button>
          )}
        </div>
        {tiles.map((photo, i) => (
          <div key={photo.id} className="hidden overflow-hidden sm:block">
            <button type="button" onClick={open(i + 1)} aria-label={t('detail.openPhoto', { current: i + 2 })} className={tile}>
              <Picture photo={photo} sizes="300px" alt={photo.alt || name} />
            </button>
          </div>
        ))}
      </div>
      {photos.length > 1 && (
        <button
          type="button"
          onClick={open(0)}
          className="absolute right-3 bottom-3 min-h-11 rounded-full border border-field bg-white px-4 text-sm font-semibold text-ink hover:bg-sand"
        >
          {t('detail.allPhotosCount', { count: photos.length })}
        </button>
      )}

      <PhotoViewer photos={photos} name={name} index={viewerIndex} onIndexChange={setViewerIndex} onClose={close} />
    </section>
  )
}
