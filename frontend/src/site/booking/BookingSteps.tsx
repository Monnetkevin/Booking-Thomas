import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/cn'

const STEPS = ['dates', 'options', 'payment'] as const

/** Étapes de la réservation : Dates (faites sur la fiche), Options, Paiement. */
export function BookingSteps({ current }: { current: 'options' | 'payment' }) {
  const { t } = useTranslation()
  const currentIndex = STEPS.indexOf(current)

  return (
    <ol aria-label={t('steps.label')} className="flex flex-wrap items-center gap-x-7 gap-y-2">
      {STEPS.map((step, index) => {
        const done = index < currentIndex
        const active = index === currentIndex
        return (
          <li key={step} aria-current={active ? 'step' : undefined} className={cn('flex items-center gap-2 text-sm', active ? 'font-bold' : 'font-medium', !done && !active && 'text-muted')}>
            <span
              aria-hidden="true"
              className={cn(
                'flex size-6.5 items-center justify-center rounded-full border-2 text-xs font-bold',
                done && 'border-accent bg-accent text-white',
                active && 'border-accent bg-white text-accent',
                !done && !active && 'border-line bg-white text-muted',
              )}
            >
              {done ? '✓' : index + 1}
            </span>
            {t(`steps.${step}`)}
            {done && <span className="sr-only">{t('steps.done')}</span>}
          </li>
        )
      })}
    </ol>
  )
}
