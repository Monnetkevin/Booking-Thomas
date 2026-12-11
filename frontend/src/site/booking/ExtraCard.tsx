import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/Button'
import { useLocale } from '@/i18n/useLocale'
import { cn } from '@/lib/cn'
import { formatEuros } from '@/lib/money'
import type { PublicExtra } from '@/site/catalog/types'

interface ExtraCardProps {
  extra: PublicExtra
  /** 0 : non choisie. */
  quantity: number
  onChange: (quantity: number) => void
}

/** Option proposée au voyageur (sans photo) : nom, prix, description, ajout ou quantité (à l'unité). */
export function ExtraCard({ extra, quantity, onChange }: ExtraCardProps) {
  const { t } = useTranslation()
  const { intlLocale } = useLocale()
  const price = extra.price === 0 ? t('extras.free') : t(`extras.pricing.${extra.pricing}`, { price: formatEuros(extra.price, intlLocale) })
  const chosen = quantity > 0

  return (
    <article className={cn('flex flex-col gap-2 rounded-[20px] bg-white p-[18px]', chosen ? 'border-2 border-accent' : 'border border-line')}>
      <div className="flex flex-wrap items-baseline justify-between gap-x-2">
        <h2 className="text-xl font-semibold">{extra.name}</h2>
        <span className="text-sm font-bold whitespace-nowrap">{price}</span>
      </div>
      {extra.description && <p className="text-sm leading-normal text-muted">{extra.description}</p>}
      <div className="mt-auto pt-2">
        {/* Bornes en aria-disabled, pas disabled : le bouton garde le focus au clavier. */}
        {extra.pricing === 'per_unit' ? (
          <div className="flex items-center gap-1.5">
            <Button
              variant="secondary"
              size="sm"
              className="px-0 w-11"
              aria-label={t('extras.less', { name: extra.name })}
              aria-disabled={!chosen}
              onClick={() => chosen && onChange(quantity - 1)}
            >
              −
            </Button>
            <strong className="w-8 text-center tabular-nums" aria-live="polite">
              {quantity}
            </strong>
            <Button
              variant="secondary"
              size="sm"
              className="px-0 w-11"
              aria-label={t('extras.more', { name: extra.name })}
              aria-disabled={quantity >= extra.max_quantity}
              onClick={() => quantity < extra.max_quantity && onChange(quantity + 1)}
            >
              +
            </Button>
          </div>
        ) : (
          <Button
            variant="secondary"
            size="sm"
            aria-label={t(chosen ? 'extras.removeNamed' : 'extras.addNamed', { name: extra.name })}
            onClick={() => onChange(chosen ? 0 : 1)}
          >
            {chosen ? t('extras.remove') : t('extras.add')}
          </Button>
        )}
      </div>
    </article>
  )
}
