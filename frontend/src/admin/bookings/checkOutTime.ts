import type { BookingDetail } from './types'

/** Heure de départ du séjour : celle convenue avec le voyageur (départ tardif), sinon celle du logement. */
export function effectiveCheckOutTime(booking: Pick<BookingDetail, 'check_out_time' | 'apartment_check_out_time'>): string {
  return booking.check_out_time ?? booking.apartment_check_out_time
}

/**
 * Heure à enregistrer pour une saisie : vide ou égale à l'heure du logement, aucune (le séjour
 * suit la fiche du logement) ; sinon l'heure convenue.
 */
export function checkOutTimeToSave(value: string, apartmentCheckOutTime: string): string | null {
  return value && value !== apartmentCheckOutTime ? value : null
}
