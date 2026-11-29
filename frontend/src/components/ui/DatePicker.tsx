import { useCallback, useId, useLayoutEffect, useRef, useState } from 'react'
import { DayPicker } from 'react-day-picker'
import { enGB, fr } from 'react-day-picker/locale'
import 'react-day-picker/style.css'
import { useTranslation } from 'react-i18next'
import { CalendarIcon } from '@/components/icons'
import { useLocale } from '@/i18n/useLocale'
import { cn } from '@/lib/cn'
import { formatDate, fromIso, toIso } from '@/lib/dates'
import { panelPosition } from './datePickerPosition'
import { controlClasses, type FieldAppearance } from './fieldStyles'
import { useDismiss } from './useDismiss'

export interface DatePickerProps {
  /** Date « AAAA-MM-JJ », ou chaîne vide. */
  value: string
  onChange: (value: string) => void
  /** Bornes « AAAA-MM-JJ » incluses. */
  min?: string
  max?: string
  /** Nom du champ, pour le calendrier ouvert (« Calendrier : Arrivée »). */
  label: string
  id?: string
  appearance?: FieldAppearance
  invalid?: boolean
  disabled?: boolean
  placeholder?: string
  'aria-labelledby'?: string
  'aria-describedby'?: string
}

/**
 * Choix d'une date dans un calendrier aux couleurs du site, à la place du champ natif
 * (dont l'apparence et le format dépendent du navigateur). La date s'affiche dans la
 * langue du site ; Échap ou un clic à côté referme le calendrier.
 */
export function DatePicker({
  value,
  onChange,
  min,
  max,
  label,
  id,
  appearance = 'field',
  invalid = false,
  disabled = false,
  placeholder,
  ...aria
}: DatePickerProps) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [open, setOpen] = useState(false)
  const [position, setPosition] = useState<{ top: number; left: number } | null>(null)
  const rootRef = useRef<HTMLDivElement>(null)
  const buttonRef = useRef<HTMLButtonElement>(null)
  const panelRef = useRef<HTMLDivElement>(null)
  const panelId = useId()
  const valueId = useId()
  // Nom accessible = libellé + texte affiché (« Arrivée Choisir », « Arrivée 12/12/2026 ») :
  // la commande vocale « Choisir » trouve le bouton.
  const labelledBy = aria['aria-labelledby'] ? `${aria['aria-labelledby']} ${valueId}` : undefined

  const close = useCallback(() => setOpen(false), [])
  useDismiss(open, rootRef, close, buttonRef)

  // Calendrier en position fixed, placé d'après le champ : jamais coupé par une modale ou un
  // conteneur qui défile. Recalculé une fois sa hauteur connue, au défilement et au redimensionnement.
  useLayoutEffect(() => {
    if (!open) return
    const place = () => {
      const field = buttonRef.current?.getBoundingClientRect()
      if (!field) return
      const height = panelRef.current?.offsetHeight ?? 0
      setPosition(panelPosition(field, height, { width: document.documentElement.clientWidth, height: window.innerHeight }))
    }
    place()
    window.addEventListener('scroll', place, true)
    window.addEventListener('resize', place)
    return () => {
      window.removeEventListener('scroll', place, true)
      window.removeEventListener('resize', place)
    }
  }, [open])

  const selected = value ? fromIso(value) : undefined
  const disabledDays = [...(min ? [{ before: fromIso(min) }] : []), ...(max ? [{ after: fromIso(max) }] : [])]

  return (
    <div ref={rootRef} className="relative">
      <button
        ref={buttonRef}
        id={id}
        type="button"
        disabled={disabled}
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-controls={open ? panelId : undefined}
        aria-invalid={invalid || undefined}
        {...aria}
        aria-labelledby={labelledBy}
        onClick={() => setOpen(!open)}
        className={controlClasses(appearance, invalid, 'flex items-center justify-between gap-2 text-left')}
      >
        <span id={valueId} className={cn('truncate', !value && 'text-muted')}>
          {value ? formatDate(value, locale === 'fr' ? 'fr-FR' : 'en-GB') : (placeholder ?? t('common.chooseDate'))}
        </span>
        <CalendarIcon aria-hidden="true" className="shrink-0 text-muted" />
      </button>

      {open && (
        <div
          ref={panelRef}
          id={panelId}
          role="dialog"
          aria-label={t('common.calendarFor', { label })}
          // Avant la première mesure : invisible mais focalisable (le calendrier prend le focus).
          style={position ?? { top: 0, left: 0, opacity: 0 }}
          className="date-picker fixed z-40 w-[min(340px,calc(100vw-32px))] rounded-[20px] border border-line bg-white p-3 shadow-[0_16px_40px_rgba(43,38,34,0.14)]"
        >
          <DayPicker
            mode="single"
            locale={locale === 'fr' ? fr : enGB}
            weekStartsOn={1}
            selected={selected}
            defaultMonth={selected ?? (min ? fromIso(min) : undefined)}
            startMonth={min ? fromIso(min) : undefined}
            endMonth={max ? fromIso(max) : undefined}
            disabled={disabledDays}
            showOutsideDays={false}
            autoFocus
            onSelect={(date) => {
              if (!date) return
              onChange(toIso(date))
              setOpen(false)
              buttonRef.current?.focus()
            }}
          />
        </div>
      )}
    </div>
  )
}
