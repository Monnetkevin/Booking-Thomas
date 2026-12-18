import { useEffect, type RefObject } from 'react'

/**
 * Garde l'élément `[aria-current]` d'une liste qui défile horizontalement centré dans la liste
 * (vignette de la photo affichée), sans faire défiler la page ni les autres conteneurs.
 */
export function useCenteredItem(list: RefObject<HTMLElement | null>, index: number): void {
  useEffect(() => {
    const element = list.current
    const item = element?.querySelector<HTMLElement>('[aria-current]')
    if (!element || !item) return
    // Instantané : Chrome interrompt un défilement animé quand un autre démarre ailleurs
    // (celui de la piste des photos), la vignette resterait hors de vue.
    element.scrollTo({ left: item.offsetLeft - (element.clientWidth - item.offsetWidth) / 2, behavior: 'instant' })
  }, [list, index])
}
