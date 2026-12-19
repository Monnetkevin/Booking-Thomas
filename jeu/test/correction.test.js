import { test } from 'node:test';
import assert from 'node:assert/strict';
import { norm, lev, juste } from '../serveur/correction.js';

test('norm retire accents, majuscules, espaces et ponctuation', () => {
  assert.equal(norm("L'Âge de glace !"), 'lagedeglace');
  assert.equal(norm('0,05 €'), '0.05');
  assert.equal(norm('Cœur'), 'coeur');
  assert.equal(norm('&'), 'et');
  assert.equal(norm(null), '');
});

test('lev compte les lettres à changer', () => {
  assert.equal(lev('raclette', 'raclete'), 1);
  assert.equal(lev('abc', 'abc'), 0);
  assert.equal(lev('', 'abc'), 3);
});

test('juste tolère les fautes de frappe selon la longueur', () => {
  const Q = { reponses: [norm('raclette'), norm('La Reine des neiges'), '47'], contient: [] };
  assert.ok(juste(Q, 'Raclete'));
  assert.ok(juste(Q, 'la reine des neige'));
  assert.ok(juste(Q, 'la reinne des neiges'));
  assert.ok(juste(Q, '47'));
  assert.ok(!juste(Q, '46'), 'pas de tolérance sur les réponses courtes');
  assert.ok(juste(Q, '47 jours'), 'un nombre suivi de son unité');
  assert.ok(!juste(Q, '470'));
  assert.ok(!juste(Q, '47.5'));
  assert.ok(!juste(Q, ''));
  assert.ok(!juste(Q, 'fondue'));
});

test('juste ignore l\'article de tête', () => {
  const Q = { reponses: [norm('raclette'), norm('lapin')], contient: [] };
  assert.ok(juste(Q, 'La raclette'));
  assert.ok(juste(Q, "l'raclette"));
  assert.ok(juste(Q, 'un lapin'));
  assert.ok(juste(Q, 'lapin'), 'un mot qui commence par « la » reste intact');
});

test('juste accepte un mot-clé contenu dans la réponse', () => {
  const Q = { reponses: ['monopoly'], contient: ['grandpere'] };
  assert.ok(juste(Q, 'Le grand-père, le père et le fils'));
  assert.ok(!juste(Q, 'le père'));
});
