/** Contenu du fichier texte des codes de secours (un par ligne, avec le site et la date). */
export function recoveryCodesText(codes: readonly string[], site: string, date: string): string {
  return [`${site} — codes de secours (${date})`, 'Chaque code ne sert qu’une fois.', '', ...codes, ''].join('\n')
}
