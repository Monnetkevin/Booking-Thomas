import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/Button'
import type { Amenity } from '../types'

interface AmenityCatalogTableProps {
  amenities: Amenity[]
  onEdit: (amenity: Amenity) => void
  onDelete: (amenity: Amenity) => void
}

/** Catalogue des équipements : libellés, logements qui les cochent, actions. */
export function AmenityCatalogTable({ amenities, onEdit, onDelete }: AmenityCatalogTableProps) {
  const { t } = useTranslation()

  return (
    <div className="relative overflow-x-auto">
      <table className="w-full min-w-[560px] text-left text-sm">
        <thead>
          <tr className="border-b border-border text-xs font-bold tracking-wide text-muted uppercase">
            <th scope="col" className="py-2 pr-4">{t('admin.amenities.columns.labelFr')}</th>
            <th scope="col" className="py-2 pr-4">{t('admin.amenities.columns.labelEn')}</th>
            <th scope="col" className="py-2 pr-4">{t('admin.amenities.columns.apartments')}</th>
            <th scope="col" className="py-2"><span className="sr-only">{t('admin.amenities.columns.actions')}</span></th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {amenities.map((amenity) => (
            <tr key={amenity.id}>
              <td className="py-3 pr-4 font-semibold">{amenity.label.fr}</td>
              <td className="py-3 pr-4">{amenity.label.en ?? <span className="text-muted">{t('admin.common.none')}</span>}</td>
              <td className="py-3 pr-4 tabular-nums">
                {amenity.apartments_count === 0 ? <span className="text-muted">{t('admin.amenities.unused')}</span> : t('admin.amenities.usedBy', { count: amenity.apartments_count })}
              </td>
              <td className="py-3 text-right whitespace-nowrap">
                <Button variant="ghost" onClick={() => onEdit(amenity)}>
                  {t('admin.common.edit')}
                </Button>
                {/* Un équipement coché sur un logement ne se supprime pas (l'API refuse aussi). */}
                {amenity.apartments_count === 0 && (
                  <Button variant="ghost" onClick={() => onDelete(amenity)}>
                    {t('admin.common.delete')}
                  </Button>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
