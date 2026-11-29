import { useEffect } from 'react'

/** Flèches gauche/droite du clavier dans la visionneuse ouverte. Échap est géré par le <dialog>. */
export function useViewerKeys(open: boolean, onStep: (delta: -1 | 1) => void): void {
  useEffect(() => {
    if (!open) return
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'ArrowLeft') onStep(-1)
      if (event.key === 'ArrowRight') onStep(1)
    }
    document.addEventListener('keydown', onKeyDown)
    return () => document.removeEventListener('keydown', onKeyDown)
  }, [open, onStep])
}
