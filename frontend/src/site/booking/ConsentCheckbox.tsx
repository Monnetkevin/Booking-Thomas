import { useId, type ReactNode } from 'react'
import { Checkbox } from '@/components/ui/Field'

interface ConsentCheckboxProps {
  label: string
  checked: boolean
  disabled: boolean
  error?: string
  onChange: (checked: boolean) => void
  /** Sous la case : lien vers le texte accepté, précision. */
  children?: ReactNode
}

/** Accord demandé avant de payer (conditions de vente, caution), avec l'erreur du serveur dessous. */
export function ConsentCheckbox({ label, checked, disabled, error, onChange, children }: ConsentCheckboxProps) {
  const errorId = useId()

  return (
    <div>
      <Checkbox
        label={label}
        checked={checked}
        disabled={disabled}
        aria-invalid={error ? true : undefined}
        aria-describedby={error ? errorId : undefined}
        onChange={(event) => onChange(event.target.checked)}
      />
      {children}
      {error && (
        <p id={errorId} className="mt-1 text-sm text-danger">
          {error}
        </p>
      )}
    </div>
  )
}
