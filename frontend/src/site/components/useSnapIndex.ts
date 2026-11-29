import { useEffect, useLayoutEffect, useRef, type RefObject } from 'react'
import { indexFromScroll } from './photoViewer'

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches

/**
 * Synchronise la photo affichée et le défilement horizontal de la piste (scroll-snap) :
 * - un changement d'index (flèche, vignette, clavier) fait défiler jusqu'à la photo,
 *   instantanément à l'ouverture, en douceur ensuite (sauf animations réduites) ;
 * - un glissement au doigt met l'index à jour, sans défilement en retour ;
 * - pendant un défilement lancé ici, les positions intermédiaires sont ignorées (sinon un
 *   second clic rapide sur « suivant » repartirait d'une photo en arrière), jusqu'à l'arrivée
 *   ou jusqu'à ce que l'utilisateur reprenne la main (doigt, molette).
 */
export function useSnapIndex(
  track: RefObject<HTMLElement | null>,
  count: number,
  index: number,
  onIndexChange: (index: number) => void,
): void {
  const fromScroll = useRef(false)
  const placed = useRef(false)
  const target = useRef<number | null>(null)

  useLayoutEffect(() => {
    const element = track.current
    if (!element) return
    if (fromScroll.current) {
      fromScroll.current = false
      return
    }
    const smooth = placed.current && !reducedMotion()
    const left = index * element.clientWidth
    target.current = Math.abs(element.scrollLeft - left) < 1 ? null : index
    element.scrollTo({ left, behavior: smooth ? 'smooth' : 'instant' })
    placed.current = true
  }, [track, index])

  useEffect(() => {
    const element = track.current
    if (!element) return
    let frame = 0
    const onScroll = () => {
      cancelAnimationFrame(frame)
      frame = requestAnimationFrame(() => {
        const visible = indexFromScroll(element.scrollLeft, element.clientWidth, count)
        if (target.current !== null) {
          if (visible === target.current) target.current = null
          return
        }
        if (visible !== index) {
          fromScroll.current = true
          onIndexChange(visible)
        }
      })
    }
    const takeOver = () => {
      target.current = null
    }
    element.addEventListener('scroll', onScroll, { passive: true })
    element.addEventListener('pointerdown', takeOver)
    element.addEventListener('touchstart', takeOver, { passive: true })
    element.addEventListener('wheel', takeOver, { passive: true })
    return () => {
      cancelAnimationFrame(frame)
      element.removeEventListener('scroll', onScroll)
      element.removeEventListener('pointerdown', takeOver)
      element.removeEventListener('touchstart', takeOver)
      element.removeEventListener('wheel', takeOver)
    }
  }, [track, count, index, onIndexChange])
}
