// Correction tolérante des réponses libres : accents, majuscules, espaces, ponctuation et petites
// fautes de frappe sont pardonnés. La régie peut toujours accepter ou refuser à la main.

/** Forme comparable d'un texte : « L'Âge de glace » → « lagedeglace », « 0,05 € » → « 0.05 ». */
export function norm(texte) {
  return String(texte ?? '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/œ/g, 'oe')
    .replace(/æ/g, 'ae')
    .replace(/&/g, 'et')
    .replace(/,/g, '.')
    .replace(/[^a-z0-9.]/g, '');
}

/** Distance de Levenshtein (nombre de lettres à changer, ajouter ou retirer). */
export function lev(a, b) {
  if (a === b) return 0;
  let prec = Array.from({ length: b.length + 1 }, (_, j) => j);
  for (let i = 1; i <= a.length; i++) {
    const cour = [i];
    for (let j = 1; j <= b.length; j++) {
      cour[j] = Math.min(prec[j] + 1, cour[j - 1] + 1, prec[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    }
    prec = cour;
  }
  return prec[b.length];
}

/** Fautes tolérées : aucune sous 5 lettres (« 47 » ≠ « 46 »), 1 jusqu'à 9 lettres, 2 au-delà. */
export function tolerance(longueur) {
  if (longueur < 5) return 0;
  return longueur >= 10 ? 2 : 1;
}

const ARTICLE = /^\s*(?:l['’]\s*|d['’]\s*|(?:le|la|les|un|une|des|du|de la|de l['’]|mon|ma|mes|son|sa|ses)\s+)/i;

/** « Un sapin » → « sapin » : l'article de tête ne doit pas faire refuser une bonne réponse. */
export function sansArticle(texte) {
  return String(texte ?? '').replace(ARTICLE, '');
}

/**
 * Vrai si `texte` correspond à une réponse acceptée.
 * Le texte est comparé tel quel et sans son article de tête.
 * @param {{reponses?: string[], contient?: string[]}} attendu formes déjà normalisées
 */
export function juste(attendu, texte) {
  const formes = [...new Set([norm(texte), norm(sansArticle(texte))])].filter(Boolean);
  if (!formes.length) return false;
  if (attendu.contient?.some((c) => c && formes[0].includes(c))) return true;
  // « 47 jours » ou « 47j » pour une réponse « 47 » : le nombre suivi d'une unité en lettres
  const nombre = (r, n) => /^\d+(\.\d+)?$/.test(r) && n.startsWith(r) && /^[a-z]+$/.test(n.slice(r.length));
  return (attendu.reponses ?? []).some((r) => formes.some((n) => r === n || nombre(r, n) || (tolerance(r.length) > 0 && lev(r, n) <= tolerance(r.length))));
}
