import { ACCEPTED_PHOTO_TYPES } from '../apartments/photoSelection'

/** Limites de l'API (SendGuestMessageRequest). */
export const MAX_ATTACHMENTS = 5
export const MAX_ATTACHMENT_BYTES = 20 * 1024 * 1024
export const ACCEPTED_ATTACHMENT_TYPES = [...ACCEPTED_PHOTO_TYPES, 'application/pdf']

export interface AttachmentSelection {
  files: File[]
  /** Fichiers écartés : autre format, ou plus de 20 Mo */
  refused: number
  /** Fichiers au-delà des 5 joints au plus */
  overLimit: number
}

/** Ajoute les fichiers choisis à ceux déjà joints, et compte ceux écartés pour le dire à l'hôte. */
export function addAttachments(current: File[], chosen: File[]): AttachmentSelection {
  const valid = chosen.filter((file) => ACCEPTED_ATTACHMENT_TYPES.includes(file.type) && file.size <= MAX_ATTACHMENT_BYTES)
  const all = [...current, ...valid]

  return { files: all.slice(0, MAX_ATTACHMENTS), refused: chosen.length - valid.length, overLimit: Math.max(0, all.length - MAX_ATTACHMENTS) }
}
