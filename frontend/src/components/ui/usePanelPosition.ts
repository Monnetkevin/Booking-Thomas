import { useLayoutEffect, useState, type RefObject } from 'react'
import { panelPosition } from './datePickerPosition'

/**
 * Position (fixed) d'un panneau ouvert sous son champ : jamais coupé par une modale ou un
 * conteneur qui défile. Calculée une fois la hauteur du panneau connue, puis au défilement et
 * au redimensionnement. `null` tant que le panneau n'est pas mesuré.
 */
export function usePanelPosition(
  open: boolean,
  anchor: RefObject<HTMLElement | null>,
  panel: RefObject<HTMLElement | null>,
): { top: number; left: number } | null {
  const [position, setPosition] = useState<{ top: number; left: number } | null>(null)

  useLayoutEffect(() => {
    if (!open) return
    const place = () => {
      const field = anchor.current?.getBoundingClientRect()
      if (!field) return
      const viewport = { width: document.documentElement.clientWidth, height: window.innerHeight }
      setPosition(panelPosition(field, panel.current?.offsetHeight ?? 0, viewport))
    }
    place()
    window.addEventListener('scroll', place, true)
    window.addEventListener('resize', place)
    return () => {
      window.removeEventListener('scroll', place, true)
      window.removeEventListener('resize', place)
    }
  }, [open, anchor, panel])

  return position
}
