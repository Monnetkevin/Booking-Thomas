import { useState, type FormEvent } from 'react'
import { Button } from '@/components/ui/Button'
import { TextField } from '@/components/ui/Field'

interface CodeFormProps {
  label: string
  submitLabel: string
  onSubmit: (value: string) => void
  pending: boolean
  error?: string
  /** « code » : 6 chiffres de l'application ; « password » : mot de passe du compte. */
  kind: 'code' | 'password'
}

/** Un champ et un bouton : premier code de l'application, ou mot de passe pour de nouveaux codes de secours. */
export function CodeForm({ label, submitLabel, onSubmit, pending, error, kind }: CodeFormProps) {
  const [value, setValue] = useState('')

  const submit = (event: FormEvent) => {
    event.preventDefault()
    onSubmit(value)
  }

  return (
    <form onSubmit={submit} noValidate className="flex flex-wrap items-end gap-3">
      <TextField
        label={label}
        className="min-w-0 flex-1 sm:max-w-xs"
        type={kind === 'password' ? 'password' : 'text'}
        inputMode={kind === 'code' ? 'numeric' : undefined}
        autoComplete={kind === 'code' ? 'one-time-code' : 'current-password'}
        required
        value={value}
        error={error}
        onChange={(event) => setValue(event.target.value)}
      />
      <Button type="submit" loading={pending}>
        {submitLabel}
      </Button>
    </form>
  )
}
