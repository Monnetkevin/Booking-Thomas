/** Secret de double authentification à scanner, pas encore actif (il l'est au premier code). */
export interface TwoFactorSetup {
  /** Clé à saisir à la main si le QR code ne peut pas être scanné. */
  secret: string
  /** Adresse otpauth:// */
  uri: string
  /** QR code de l'adresse, en SVG. */
  qr_svg: string
}
