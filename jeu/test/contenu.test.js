import { test } from 'node:test';
import assert from 'node:assert/strict';
import { writeFile, mkdtemp } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { verifier, charger, empreinte, verifierEmpreinte } from '../serveur/contenu.js';

const minimal = () => ({
  code: '12',
  manches: [
    { titre: 'Un', questions: [{ question: 'Capitale de la France ?', reponses: ['Paris'] }] },
    { titre: 'Deux', questions: [{ type: 'vf', question: 'Le ciel est bleu ?', bonne: true }] },
  ],
  rattrapage: [{ question: 'Deux plus deux ?', reponses: ['4', 'quatre'] }],
  finale: { prenom: 'Thomas', question: 'Le mot secret ?', reponses: ['Cocon'] },
});

test('le fichier d\'exemple est valide', async () => {
  const r = await charger(new URL('../contenu/questions.exemple.json', import.meta.url).pathname, '/inexistant');
  assert.deepEqual(r.erreurs, []);
  assert.equal(r.contenu.manches.length, 6);
  assert.equal(r.contenu.code, '241226');
});

test('un contenu minimal est complété avec les valeurs par défaut', () => {
  const r = verifier(minimal());
  assert.deepEqual(r.erreurs, []);
  const Q = r.contenu.manches[0].questions[0];
  assert.equal(Q.type, 'texte');
  assert.equal(Q.duree, 35);
  assert.equal(Q.affiche, 'Paris');
  assert.deepEqual(Q.reponses, ['paris']);
  assert.deepEqual(r.contenu.finale.reponses, ['cocon']);
});

test('chaque erreur indique son emplacement', () => {
  const c = minimal();
  c.code = '123';
  c.manches[0].questions.push({ type: 'quiz', question: 'x' });
  c.manches[1].questions[0].bonne = 'oui';
  c.manches[1].questions.push({ type: 'defi', question: 'Mime' });
  c.manches[1].questions.push({ question: 'Photo', reponses: ['a'], photo: '../etc/passwd' });
  delete c.finale.reponses;
  const r = verifier(c);
  assert.equal(r.contenu, null);
  const texte = r.erreurs.join('\n');
  assert.match(texte, /^code : 3 chiffres pour 2 manches/m);
  assert.match(texte, /manches\[0\]\.questions\[1\]\.type : « quiz » inconnu/);
  assert.match(texte, /manches\[1\]\.questions\[0\]\.bonne : true \(vrai\) ou false/);
  assert.match(texte, /manches\[1\]\.questions\[1\]\.mot : mot ou expression/);
  assert.match(texte, /manches\[1\]\.questions\[2\]\.photo : nom de fichier invalide/);
  assert.match(texte, /finale\.reponses : au moins une réponse/);
});

test('un JSON mal formé est signalé sans planter', async () => {
  const dossier = await mkdtemp(join(tmpdir(), 'quiz-'));
  await writeFile(join(dossier, 'q.json'), '{ "code": "1", }');
  const r = await charger(join(dossier, 'q.json'), dossier);
  assert.equal(r.contenu, null);
  assert.match(r.erreurs[0], /JSON invalide/);
});

test('les médias absents sont signalés en avertissement', async () => {
  const dossier = await mkdtemp(join(tmpdir(), 'quiz-'));
  const c = minimal();
  c.manches[0].questions[0].photo = 'bebe.jpg';
  c.manches[0].questions[0].son = 'moteur';
  await writeFile(join(dossier, 'q.json'), JSON.stringify(c));
  const r = await charger(join(dossier, 'q.json'), dossier);
  assert.ok(r.contenu);
  assert.deepEqual(r.avertissements, ['média absent : medias/bebe.jpg']);
});

test('empreinte de la réponse secrète', () => {
  const e = empreinte('Le Cocon', '0123456789abcdef0123456789abcdef');
  assert.ok(verifierEmpreinte(e, 'le cocon'));
  assert.ok(!verifierEmpreinte(e, 'cocon'));
  const c = minimal();
  c.finale = { prenom: 'Thomas', question: '?', empreinte: e };
  assert.deepEqual(verifier(c).erreurs, []);
});

test('indices progressifs : réservés aux questions texte, 1 à 5 textes', () => {
  const base = (q) => verifier({ code: '1', manches: [{ titre: 'A', questions: [q] }], finale: { prenom: 'T', question: '?', reponses: ['x'] } });
  assert.deepEqual(base({ question: 'Film ?', reponses: ['x'], indices: ['a', 'b'], duree: 30 }).erreurs, []);
  assert.equal(base({ question: 'Film ?', reponses: ['x'], indices: ['a', 'b'], duree: 30 }).contenu.manches[0].questions[0].duree, 30);
  assert.match(base({ type: 'vf', question: 'Vrai ?', bonne: true, indices: ['a'] }).erreurs.join(), /indices/);
  assert.match(base({ question: 'Film ?', reponses: ['x'], indices: [] }).erreurs.join(), /indices/);
  assert.match(base({ question: 'Film ?', reponses: ['x'], indices: ['a', ''] }).erreurs.join(), /indices/);
});
