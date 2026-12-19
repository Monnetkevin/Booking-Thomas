// Vérifie un fichier de questions avant la soirée : npm run verifier -- chemin/questions.json [dossier medias]
import { resolve, dirname, join } from 'node:path';
import { charger } from '../serveur/contenu.js';

const fichier = resolve(process.argv[2] ?? 'donnees/questions.json');
const medias = resolve(process.argv[3] ?? join(dirname(fichier), 'medias'));
const r = await charger(fichier, medias);
for (const e of r.erreurs) console.log(`✗ ${e}`);
for (const a of r.avertissements) console.log(`⚠ ${a}`);
if (r.contenu) {
  const nb = r.contenu.manches.reduce((n, m) => n + m.questions.length, 0);
  console.log(`✓ ${fichier} : ${r.contenu.manches.length} manches, ${nb} questions, ${r.contenu.rattrapage.length} de rattrapage, code ${r.contenu.code}.`);
}
process.exit(r.contenu ? 0 : 1);
