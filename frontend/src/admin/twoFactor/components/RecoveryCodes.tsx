import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/Alert'
import { Button } from '@/components/ui/Button'
import { saveFile } from '@/lib/saveFile'
import { recoveryCodesText } from '../recoveryCodesText'

/** Codes de secours, montrés une seule fois : liste, et fichier texte à enregistrer. */
export function RecoveryCodes({ codes }: { codes: readonly string[] }) {
  const { t } = useTranslation()
  const download = () =>
    saveFile(
      { blob: new Blob([recoveryCodesText(codes, t('site.name'), new Date().toLocaleDateString('fr-FR'))], { type: 'text/plain' }), filename: null },
      'codes-de-secours.txt',
    )

  return (
    <div className="space-y-4">
      <Alert tone="warning">{t('admin.twoFactor.recovery.warning')}</Alert>
      <ul className="grid grid-cols-2 gap-2 font-mono text-sm" aria-label={t('admin.twoFactor.recovery.title')}>
        {codes.map((code) => (
          <li key={code} className="rounded-md bg-cream px-3 py-2 text-center">
            {code}
          </li>
        ))}
      </ul>
      <Button variant="secondary" onClick={download}>
        {t('admin.twoFactor.recovery.download')}
      </Button>
    </div>
  )
}
