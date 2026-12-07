import { useTranslation } from 'react-i18next'
import { CopyField } from '@/components/ui/CopyField'
import type { TwoFactorSetup } from '../types'

/**
 * QR code à scanner avec l'application d'authentification, et la clé pour la saisir à la main.
 * Le SVG est affiché comme image (jamais injecté dans la page).
 */
export function QrCodeSetup({ setup }: { setup: TwoFactorSetup }) {
  const { t } = useTranslation()
  const src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(setup.qr_svg)}`

  return (
    <div className="space-y-4">
      <ol className="list-decimal space-y-1 pl-5 text-sm">
        <li>{t('admin.twoFactor.setup.stepApp')}</li>
        <li>{t('admin.twoFactor.setup.stepScan')}</li>
        <li>{t('admin.twoFactor.setup.stepCode')}</li>
      </ol>
      <img src={src} alt={t('admin.twoFactor.setup.qrAlt')} width={192} height={192} className="rounded-md bg-white p-2" />
      <CopyField label={t('admin.twoFactor.setup.secret')} value={setup.secret} />
    </div>
  )
}
