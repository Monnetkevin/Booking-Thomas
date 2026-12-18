// Serveur réel lancé dans un processus à part, avec de vrais WebSocket (télé, régie, téléphones).
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, writeFile, readFile, mkdir } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { once } from 'node:events';
import WebSocket from 'ws';

const PORT = 3900 + Math.floor(Math.random() * 90);
const BASE = `http://127.0.0.1:${PORT}`;
const REGIE = 'jeton-regie-de-test-123';
const TV = 'jeton-tele-de-test-12345';
let serveur;
let dossier;

const contenu = (titre) => ({
  titre,
  code: '7',
  manches: [{ titre: 'Seule', questions: [{ question: 'Couleur du cheval blanc d\'Henri IV ?', reponses: ['blanc'] }] }],
  rattrapage: [],
  finale: { prenom: 'Thomas', question: 'Secret ?', reponses: ['cocon'] },
});

before(async () => {
  dossier = await mkdtemp(join(tmpdir(), 'quiz-serveur-'));
  await mkdir(join(dossier, 'medias'));
  await writeFile(join(dossier, 'medias', 'photo.jpg'), 'image');
  await writeFile(join(dossier, 'questions.json'), JSON.stringify(contenu('Quiz de test')));
  serveur = spawn(process.execPath, ['serveur/index.js'], {
    env: { ...process.env, PORT, DONNEES: dossier, REGIE_JETON: REGIE, TV_JETON: TV, NODE_ENV: 'production', CODE_SURPRISE: 'abcd-efgh-jkmn' },
    stdio: ['ignore', 'pipe', 'inherit'],
  });
  for await (const ligne of serveur.stdout) if (String(ligne).includes('Quiz prêt')) break;
});
after(() => serveur?.kill());

/** Client WebSocket qui garde le dernier état reçu et attend les messages voulus. */
async function client(bonjour, origin) {
  const ws = new WebSocket(`ws://127.0.0.1:${PORT}/ws`, origin ? { origin } : {});
  const c = { ws, etat: null, messages: [] };
  ws.on('message', (d) => {
    const m = JSON.parse(d);
    if (m.type === 'etat') c.etat = m.etat;
    c.messages.push(m);
  });
  await once(ws, 'open');
  c.envoyer = (type, donnees = {}) => ws.send(JSON.stringify({ type, ...donnees }));
  c.attendre = async (fn) => {
    for (let i = 0; i < 100; i++) {
      if (c.etat && fn(c.etat)) return c.etat;
      await new Promise((r) => setTimeout(r, 20));
    }
    throw new Error(`Attente trop longue : ${JSON.stringify(c.etat).slice(0, 300)}`);
  };
  c.retour = async (action) => {
    for (let i = 0; i < 100; i++) {
      const m = c.messages.find((x) => x.type === 'retour' && x.action === action);
      if (m) return (c.messages = c.messages.filter((x) => x !== m)), m;
      await new Promise((r) => setTimeout(r, 20));
    }
    throw new Error(`Pas de retour pour ${action}`);
  };
  c.envoyer('bonjour', bonjour);
  return c;
}

test('pages, médias protégés et en-têtes de sécurité', async () => {
  const r = await fetch(`${BASE}/jouer`);
  assert.equal(r.status, 200);
  assert.match(r.headers.get('content-security-policy'), /script-src 'self'/);
  assert.equal((await fetch(`${BASE}/medias/photo.jpg`)).status, 403);
  assert.equal((await fetch(`${BASE}/medias/photo.jpg?jeton=mauvais`)).status, 403);
  const m = await fetch(`${BASE}/medias/photo.jpg?jeton=${TV}`);
  assert.equal(await m.text(), 'image');
  const plage = await fetch(`${BASE}/medias/photo.jpg?jeton=${TV}`, { headers: { Range: 'bytes=1-2' } });
  assert.equal(plage.status, 206);
  assert.equal(await plage.text(), 'ma');
  assert.equal((await fetch(`${BASE}/medias/../questions.json?jeton=${TV}`)).status, 404);
  assert.equal((await fetch(`${BASE}/static/../serveur/index.js`)).status, 404);
  assert.match(await (await fetch(`${BASE}/qr.svg`)).text(), /^<svg/);
});

test('la régie et la télé exigent leur jeton ; les autres sites sont refusés', async () => {
  const intrus = await client({ role: 'regie', jeton: TV });
  await new Promise((r) => setTimeout(r, 100));
  assert.equal(intrus.messages[0].type, 'refus');
  intrus.ws.close();

  const ailleurs = new WebSocket(`ws://127.0.0.1:${PORT}/ws`, { origin: 'https://pirate.example' });
  const [err] = await Promise.race([once(ailleurs, 'error'), once(ailleurs, 'unexpected-response')]);
  assert.ok(err);
});

test('une question jouée de bout en bout par deux téléphones', async () => {
  const tv = await client({ role: 'tv', jeton: TV });
  const regie = await client({ role: 'regie', jeton: REGIE });
  const kevin = await client({ role: 'joueur', id: 'kevin-telephone' });
  const thomas = await client({ role: 'joueur', id: 'thomas-telephone' });
  await kevin.attendre((e) => e.vue === 'inscription');
  kevin.envoyer('rejoindre', { id: 'kevin-telephone', nom: 'Kevin', av: '🦌' });
  thomas.envoyer('rejoindre', { id: 'thomas-telephone', nom: 'Thomas', av: '🎅' });
  await tv.attendre((e) => e.joueurs.length === 2 && e.joueurs.every((j) => j.connecte));
  await regie.attendre((e) => e.thomas !== null);

  regie.envoyer('suivant');
  regie.envoyer('suivant');
  regie.envoyer('suivant');
  await tv.attendre((e) => e.vue === 'question');
  assert.equal(tv.etat.question.affiche, undefined);
  assert.equal(regie.etat.question.affiche, 'blanc');

  kevin.envoyer('repondre', { valeur: 'Blanc !' });
  assert.equal((await kevin.retour('repondre')).recu, true);
  await kevin.attendre((e) => e.reponse === 'Blanc !');
  thomas.envoyer('repondre', { valeur: 'gris' });
  await tv.attendre((e) => e.vue === 'reponse');
  assert.equal(tv.etat.question.affiche, 'blanc');
  assert.equal(tv.etat.reussi, true);
  await kevin.attendre((e) => e.vue === 'reponse' && e.verdict.ok);
  await thomas.attendre((e) => e.vue === 'reponse' && !e.verdict.ok);

  // Questions corrigées au dernier moment : un fichier invalide ne casse rien
  await writeFile(join(dossier, 'questions.json'), '{ cassé');
  regie.envoyer('recharger');
  const r1 = await regie.retour('recharger');
  assert.equal(r1.recharge, false);
  await regie.attendre((e) => e.contenu.erreurs.length === 1);
  assert.equal(tv.etat.titre, 'Quiz de test');
  await writeFile(join(dossier, 'questions.json'), JSON.stringify(contenu('Quiz corrigé')));
  regie.envoyer('recharger');
  assert.equal((await regie.retour('recharger')).recharge, true);
  await tv.attendre((e) => e.titre === 'Quiz corrigé');

  // Un joueur ne peut pas piloter la partie
  kevin.envoyer('suivant');
  await new Promise((r) => setTimeout(r, 100));
  assert.equal(tv.etat.vue, 'reponse');

  // Jusqu'à la finale
  regie.envoyer('suivant'); // bilan (1 sur 1)
  await tv.attendre((e) => e.vue === 'bilan' && e.chiffres === '7');
  regie.envoyer('suivant'); // classement
  regie.envoyer('suivant'); // podium
  regie.envoyer('suivant'); // finale
  await thomas.attendre((e) => e.vue === 'finale' && e.finale);
  assert.equal(kevin.etat.finale, undefined);
  thomas.envoyer('finale', { valeur: 'Cocon' });
  assert.equal((await thomas.retour('finale')).ok, true);
  await thomas.attendre((e) => e.lien === 'https://lespetitscoconsdumans.fr/#ABCDEFGHJKMN');
  thomas.envoyer('ouvrir');
  await tv.attendre((e) => e.vue === 'ouvert');
  assert.ok(!JSON.stringify(tv.etat).includes('ABCDEFGHJKMN'));

  // Le téléphone de Kevin se reconnecte (veille) : il retrouve sa place
  kevin.ws.close();
  await tv.attendre((e) => e.joueurs.some((j) => j.nom === 'Kevin' && !j.connecte));
  const kevin2 = await client({ role: 'joueur', id: 'kevin-telephone' });
  await kevin2.attendre((e) => e.moi?.nom === 'Kevin' && e.vue === 'ouvert');

  // La partie est enregistrée sur le disque
  await new Promise((r) => setTimeout(r, 400));
  const sauvee = JSON.parse(await readFile(join(dossier, 'etat.json'), 'utf8'));
  assert.equal(sauvee.vue, 'ouvert');
  for (const c of [tv, regie, thomas, kevin2]) c.ws.close();
});
