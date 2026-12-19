// Empreinte de la réponse secrète de la finale, pour ne pas l'écrire en clair dans questions.json :
//   node outils/empreinte.mjs "la réponse"
// puis remplacer "reponses" par "empreinte": "<résultat>" dans "finale". La réponse est alors
// comparée sans tolérance aux fautes de frappe (accents, majuscules et espaces restent ignorés).
import { randomBytes } from 'node:crypto';
import { empreinte } from '../serveur/contenu.js';

const reponse = process.argv.slice(2).join(' ');
if (!reponse.trim()) {
  console.error('Usage : node outils/empreinte.mjs "la réponse"');
  process.exit(1);
}
console.log(empreinte(reponse, randomBytes(16).toString('hex')));
