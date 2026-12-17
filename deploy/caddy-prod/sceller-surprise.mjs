#!/usr/bin/env node
// Scelle la surprise de la page « site en construction » : chiffre un message HTML avec un code
// et l'écrit dans conf/construction/index.html. La page ne la déchiffre qu'avec ce code, après le
// compte à rebours. Le dépôt est public : ni le code ni le message en clair ne sont versionnés.
//
//   node deploy/caddy-prod/sceller-surprise.mjs --message ~/surprise.html            (code tiré au hasard)
//   node deploy/caddy-prod/sceller-surprise.mjs --message ~/surprise.html --code ABCD-EFGH-JKLM
//
// Affiche le code et l'adresse à mettre dans le QR code. Committer ensuite index.html.
import { readFileSync, writeFileSync } from 'node:fs';
import { randomInt, webcrypto } from 'node:crypto';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const PAGE = join(dirname(fileURLToPath(import.meta.url)), 'conf/construction/index.html');
const ADRESSE = 'https://lespetitscoconsdumans.fr/';
const ITERATIONS = 600_000;
// Sans 0/O, 1/I/L, 2/Z, 5/S, 8/B : lisible à la main
const ALPHABET = 'ACDEFGHJKMNPQRTUVWXY34679';

function argument(nom) {
  const i = process.argv.indexOf(`--${nom}`);
  return i === -1 ? undefined : process.argv[i + 1];
}

const fichier = argument('message');
if (!fichier) {
  console.error('Usage : node deploy/caddy-prod/sceller-surprise.mjs --message <fichier.html> [--code <code>]');
  process.exit(1);
}

// Même normalisation que la page : lettres et chiffres, en majuscules
const normaliser = (texte) => texte.toUpperCase().replace(/[^A-Z0-9]/g, '');
const code = argument('code')
  ?? Array.from({ length: 3 }, () => Array.from({ length: 4 }, () => ALPHABET[randomInt(ALPHABET.length)]).join('')).join('-');
if (normaliser(code).length < 10) {
  console.error('Code trop court : 10 lettres ou chiffres au moins (la page est publique, il doit résister aux essais).');
  process.exit(1);
}

const message = readFileSync(fichier, 'utf8');
const sel = webcrypto.getRandomValues(new Uint8Array(16));
const iv = webcrypto.getRandomValues(new Uint8Array(12));
const matière = await webcrypto.subtle.importKey('raw', new TextEncoder().encode(normaliser(code)), 'PBKDF2', false, ['deriveKey']);
const clé = await webcrypto.subtle.deriveKey(
  { name: 'PBKDF2', hash: 'SHA-256', salt: sel, iterations: ITERATIONS },
  matière, { name: 'AES-GCM', length: 256 }, false, ['encrypt'],
);
const chiffré = new Uint8Array(await webcrypto.subtle.encrypt({ name: 'AES-GCM', iv }, clé, new TextEncoder().encode(message)));

const base64 = (octets) => Buffer.from(octets).toString('base64');
const scellé = JSON.stringify({ version: 1, iterations: ITERATIONS, sel: base64(sel), iv: base64(iv), donnees: base64(chiffré) });

const page = readFileSync(PAGE, 'utf8');
const balise = /(<script type="application\/json" id="scellé">)[^<]*(<\/script>)/;
if (!balise.test(page)) {
  console.error(`Balise <script id="scellé"> introuvable dans ${PAGE}`);
  process.exit(1);
}
writeFileSync(PAGE, page.replace(balise, `$1${scellé}$2`));

console.log(`Surprise scellée dans ${PAGE}`);
console.log(`Code à imprimer sous le QR code : ${code}`);
console.log(`Adresse du QR code              : ${ADRESSE}#${normaliser(code)}`);
