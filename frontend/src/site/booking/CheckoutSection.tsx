import { useId, type ReactNode } from 'react'
import { Card } from '@/components/ui/Card'

/** Carte titrée de l'écran de paiement (coordonnées, paiement). */
export function CheckoutSection({ title, children }: { title: string; children: ReactNode }) {
  const titleId = useId()

  return (
    <section aria-labelledby={titleId}>
      <Card className="flex flex-col gap-4">
        <h2 id={titleId} className="text-[22px] font-semibold">
          {title}
        </h2>
        {children}
      </Card>
    </section>
  )
}
