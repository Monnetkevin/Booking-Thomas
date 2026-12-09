import { ApiError } from '@/lib/api'
import type { BookingRequest } from './types'

/** Saisie du voyageur à l'écran de paiement. */
export interface CheckoutFormValues {
  name: string
  email: string
  phone: string
  /** Code pays ISO 3166-1 alpha-2. */
  country: string
  message: string
  acceptTerms: boolean
}

export const emptyCheckoutForm: CheckoutFormValues = { name: '', email: '', phone: '', country: 'FR', message: '', acceptTerms: false }

/** Requête POST /api/bookings : séjour, coordonnées sans espaces superflus, message vide omis. */
export function bookingRequest(
  slug: string,
  stay: { arrival: string; departure: string; adults: number; children: number },
  values: CheckoutFormValues,
  captchaToken: string | null,
  coupon: string | null,
): BookingRequest {
  const message = values.message.trim()

  return {
    apartment: slug,
    ...stay,
    name: values.name.trim(),
    email: values.email.trim(),
    phone: values.phone.trim(),
    country: values.country,
    message: message === '' ? null : message,
    accept_terms: values.acceptTerms,
    captcha_token: captchaToken,
    coupon,
  }
}

/** Échec de la réservation : champs à corriger, dates prises entre-temps, paiement indisponible, autre. */
export type CheckoutFailure = 'fields' | 'conflict' | 'unavailable' | 'other'

export function checkoutFailure(error: unknown): CheckoutFailure | null {
  if (!error) return null
  if (!(error instanceof ApiError)) return 'other'
  switch (error.status) {
    case 422:
      return 'fields'
    case 409:
      return 'conflict'
    case 503:
      return 'unavailable'
    default:
      return 'other'
  }
}

/** Codes ISO 3166-1 alpha-2 proposés au voyageur. */
const COUNTRIES =
  'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(
    ' ',
  )

/** Pays dans la langue de la page, triés par nom. */
export function countryOptions(locale: 'fr' | 'en'): { value: string; label: string }[] {
  const names = new Intl.DisplayNames([locale], { type: 'region' })

  return COUNTRIES.map((code) => ({ value: code, label: names.of(code) ?? code })).sort((a, b) => a.label.localeCompare(b.label, locale))
}
