import { useId, useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/Button'
import { TextField } from '@/components/ui/Field'

interface CouponFieldProps {
  /** Code retenu, ou null tant qu'aucun n'est appliqué. */
  applied: string | null
  onApply: (code: string) => void
  onRemove: () => void
  /** Vérification ou réservation en cours : ni nouveau code, ni retrait. */
  pending: boolean
  error: string | null
}

/** Saisie du code promo ; une fois appliqué, bandeau avec « Retirer ». */
export function CouponField({ applied, onApply, onRemove, pending, error }: CouponFieldProps) {
  const { t } = useTranslation()
  const [code, setCode] = useState('')
  const errorId = useId()

  if (applied) {
    return (
      <div className="flex items-center justify-between gap-3 rounded-[10px] bg-success-soft px-3.5 py-2.5 text-sm text-success" role="status">
        <span>{t('checkout.couponApplied', { code: applied })}</span>
        <button type="button" className="min-h-11 font-semibold underline underline-offset-4 disabled:opacity-50" disabled={pending} onClick={onRemove}>
          {t('checkout.couponRemove')}
        </button>
      </div>
    )
  }

  // Pas de <form> imbriqué dans celui de la page : « Entrée » applique le code sans payer.
  const apply = (event?: FormEvent) => {
    event?.preventDefault()
    if (!pending && code.trim() !== '') onApply(code.trim())
  }

  return (
    <div className="flex flex-col gap-1.5">
      <div className="flex items-end gap-2">
      <TextField
        label={t('checkout.coupon')}
        value={code}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? errorId : undefined}
        maxLength={40}
        autoComplete="off"
        className="flex-1"
        onChange={(event) => setCode(event.target.value)}
        onKeyDown={(event) => {
          if (event.key === 'Enter') apply(event)
        }}
      />
        <Button type="button" variant="secondary" loading={pending} onClick={() => apply()}>
          {t('checkout.couponApply')}
        </Button>
      </div>
      {error && (
        <p id={errorId} role="alert" className="text-sm text-danger">
          {error}
        </p>
      )}
    </div>
  )
}
