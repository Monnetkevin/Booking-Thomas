/** Formats acceptés par l'API (UploadPhotosRequest), annoncés par le navigateur. */
export const ACCEPTED_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/avif']

/** Photos envoyées en une seule fois au plus (UploadPhotosRequest). */
export const MAX_PHOTOS_PER_UPLOAD = 10

export interface PhotoSelection {
  accepted: File[]
  /** Fichiers d'un autre format (HEIC, GIF…), écartés avant l'envoi */
  wrongFormat: number
  /** Photos au-delà des 10 envoyées à la fois */
  overLimit: number
}

/** Tri des fichiers choisis : ceux qui seront envoyés et ceux écartés, pour le dire à l'hôte. */
export function selectPhotos(files: File[]): PhotoSelection {
  const valid = files.filter((file) => ACCEPTED_PHOTO_TYPES.includes(file.type))

  return {
    accepted: valid.slice(0, MAX_PHOTOS_PER_UPLOAD),
    wrongFormat: files.length - valid.length,
    overLimit: Math.max(0, valid.length - MAX_PHOTOS_PER_UPLOAD),
  }
}
