import { test, beforeEach, afterEach, mock } from 'node:test';
import assert from 'node:assert/strict';
import { verifier } from '../serveur/contenu.js';
import { Partie, DUREE_TIRAGE } from '../serveur/partie.js';

const contenu = verifier({
  code: '42',
  manches: [
    {
      titre: 'Un',
      questions: [
        { question: 'Capitale de la France ?', reponses: ['Paris'] },
        { type: 'vf', question: 'Le ciel est bleu ?', bonne: true },
        { type: 'vote', question: 'Qui ronfle ?' },
      ],
    },
    {
      titre: 'Deux',
      questions: [
        { type: 'nom', question: 'Qui a dit ça ?', bonne: 'Mamie', choix: ['Papi'] },
        { type: 'defi', question: 'Mime', mot: 'Un pingouin qui fait du ski', contient: ['pingouin'] },
      ],
    },
  ],
  rattrapage: [{ question: 'Deux plus deux ?', reponses: ['4'] }],
  finale: { prenom: 'Thomas', question: 'Le mot secret ?', reponses: ['cocon'] },
}).contenu;

let horloge;
let p;
const avancer = (ms) => {
  horloge += ms;
  mock.timers.tick(ms);
};
const ids = { kevin: 'kevin-0000', thomas: 'thomas-000', lea: 'lea-000000', mamie: 'mamie-0000' };

beforeEach(() => {
  mock.timers.enable({ apis: ['setTimeout'] });
  horloge = 1_000_000;
  p = new Partie({ contenu, maintenant: () => horloge, aleatoire: () => 0.1, lienFinal: 'https://site.test/#CODE' });
  p.rejoindre(ids.kevin, 'Kevin', '🦌');
  p.rejoindre(ids.thomas, 'thomas', '🎅');
  p.rejoindre(ids.lea, 'Léa', '⛄');
  p.rejoindre(ids.mamie, 'Mamie', '🍪');
});
afterEach(() => mock.timers.reset());

test('inscription : prénoms uniques, Thomas reconnu, identifiant vérifié', () => {
  assert.equal(p.E.thomas, ids.thomas);
  assert.equal(p.rejoindre('autre-kevin', 'KÉVIN').nom, 'KÉVIN 2');
  assert.ok(p.rejoindre('x', 'Bob').erreur);
  assert.ok(p.rejoindre('bob-000000', '   ').erreur);
  // Un téléphone qui revient garde sa place
  p.rejoindre(ids.lea, 'Léa B', '🐶');
  assert.equal(p.E.joueurs.length, 5);
  assert.equal(p.joueur(ids.lea).nom, 'Léa B');
});

test('une partie complète, du salon à l\'ouverture de la boîte', () => {
  p.suivant(); // histoire
  p.suivant(); // manche 1
  assert.equal(p.E.vue, 'manche');
  p.suivant(); // question texte
  assert.equal(p.E.vue, 'question');
  assert.equal(p.vueTV().question.affiche, undefined, 'la télé ne voit pas la réponse avant la révélation');

  avancer(2000);
  assert.deepEqual(p.repondre(ids.kevin, 'paris'), { recu: true, txt: 'paris' });
  assert.ok(p.repondre(ids.kevin, 'Paris').erreur, 'une seule réponse');
  p.repondre(ids.thomas, 'Pariss');
  p.repondre(ids.lea, 'Lyon');
  p.repondre(ids.mamie, 'Marseille');
  assert.equal(p.E.vue, 'question');
  avancer(800); // tout le monde a répondu : révélation automatique
  assert.equal(p.E.vue, 'reponse');
  assert.equal(p.E.reussi, true, '2 sur 4 = la moitié de la table');
  assert.equal(p.joueur(ids.kevin).score, Math.round(1000 * (1 - 2 / 35 / 4)));
  assert.equal(p.joueur(ids.lea).score, 0);

  // Correction de la régie : Léa refusée à tort ? On l'accepte, puis on annule
  p.basculer(ids.lea);
  assert.ok(p.joueur(ids.lea).score > 0);
  p.basculer(ids.lea);
  assert.equal(p.joueur(ids.lea).score, 0);

  p.suivant(); // vrai ou faux
  p.repondre(ids.kevin, true);
  p.repondre(ids.thomas, false);
  avancer(15_000); // fin du chrono
  assert.equal(p.E.vue, 'reponse');
  assert.equal(p.E.reussi, false, '1 sur 4');

  p.suivant(); // vote
  assert.deepEqual(p.vueJoueur(ids.kevin).choix.map((c) => c.nom), ['Kevin', 'thomas', 'Léa', 'Mamie']);
  p.repondre(ids.kevin, 'Mamie');
  assert.ok(p.repondre(ids.lea, 'Inconnu').erreur);
  p.suivant();
  assert.equal(p.E.reussi, true, 'un vote est toujours réussi');
  assert.equal(p.joueur(ids.kevin).dernier, 200);

  p.suivant(); // bilan : 2 sur 3, seuil ceil(3 × 0,6) = 2
  assert.equal(p.E.vue, 'bilan');
  assert.equal(p.E.gagne, true);
  assert.equal(p.vueTV().chiffres, '4');

  p.suivant(); // classement
  p.suivant(); // manche 2
  p.suivant(); // question « nom »
  const choix = p.vueJoueur(ids.lea).choix.map((c) => c.nom).sort();
  assert.deepEqual(choix, ['Mamie', 'Papi']);
  p.repondre(ids.kevin, 'Papi');
  p.suivant();
  assert.equal(p.E.reussi, false);

  p.suivant(); // défi : tirage au sort
  assert.equal(p.E.vue, 'tirage');
  const [mimeur] = p.E.mimeurs;
  avancer(DUREE_TIRAGE);
  assert.equal(p.E.vue, 'question');
  assert.equal(p.vueJoueur(mimeur).question.mot, 'Un pingouin qui fait du ski');
  const devin = Object.values(ids).find((id) => id !== mimeur);
  assert.equal(p.vueJoueur(devin).question.mot, undefined, 'les autres ne voient pas le mot');
  assert.equal(p.vueTV().question.mot, undefined);
  assert.ok(p.repondre(mimeur, 'pingouin').erreur);
  assert.equal(p.repondre(devin, 'un manchot').ok, false);
  assert.equal(p.repondre(devin, 'Pingouin à ski').ok, true);
  avancer(1200);
  assert.equal(p.E.vue, 'reponse');
  assert.equal(p.joueur(devin).dernier, 800);
  assert.equal(p.joueur(mimeur).dernier, 500);

  p.suivant(); // bilan : 1 sur 2, seuil 2 → rattrapage
  assert.equal(p.E.gagne, false);
  p.suivant();
  assert.equal(p.E.vue, 'question');
  assert.equal(p.cur().question, 'Deux plus deux ?');
  p.suivant(); // personne n'a répondu
  p.suivant(); // bilan du rattrapage : raté
  assert.equal(p.E.gagne, false);
  assert.equal(p.E.genereux, false);
  p.suivant(); // second rattrapage
  p.suivant();
  p.suivant();
  assert.equal(p.E.genereux, true, 'au second rattrapage raté, le chiffre est accordé');
  assert.equal(p.vueTV().chiffres, '42');

  p.suivant(); // classement
  p.suivant(); // podium
  assert.equal(p.E.vue, 'podium');
  p.suivant(); // finale
  assert.equal(p.E.vue, 'finale');
  assert.equal(p.vueJoueur(ids.kevin).finale, undefined, 'seul Thomas voit la question secrète');
  assert.equal(p.vueJoueur(ids.thomas).finale.question, 'Le mot secret ?');
  assert.ok(p.repondreFinale(ids.kevin, 'cocon').erreur);
  assert.ok(p.ouvrir(ids.thomas).erreur, 'pas avant la bonne réponse');
  assert.deepEqual(p.repondreFinale(ids.thomas, 'papillon'), { ok: false });
  assert.deepEqual(p.repondreFinale(ids.thomas, 'Le Cocon'.slice(3)), { ok: true });
  assert.equal(p.vueJoueur(ids.thomas).lien, 'https://site.test/#CODE');
  assert.equal(p.vueJoueur(ids.kevin).lien, undefined);
  assert.equal(JSON.stringify(p.vueTV()).includes('CODE'), false, 'le lien ne passe jamais par la télé');
  p.ouvrir(ids.thomas);
  assert.equal(p.E.vue, 'ouvert');
  assert.ok(p.suivant().erreur);
});

test('la question secrète limite les essais', () => {
  p.E.vue = 'finale';
  for (let i = 0; i < 5; i++) assert.equal(p.repondreFinale(ids.thomas, `faux ${i}`).ok, false);
  const r = p.repondreFinale(ids.thomas, 'cocon');
  assert.equal(r.ok, false);
  assert.ok(r.attente > 0);
  horloge += 61_000;
  assert.equal(p.repondreFinale(ids.thomas, 'cocon').ok, true);
});

test('un serveur redémarré reprend la question et son chrono', () => {
  p.suivant();
  p.suivant();
  p.suivant();
  avancer(10_000);
  p.repondre(ids.kevin, 'Paris');
  const sauvegarde = JSON.parse(JSON.stringify(p.exporter()));
  mock.timers.reset();
  mock.timers.enable({ apis: ['setTimeout'] });

  const q = new Partie({ contenu, maintenant: () => horloge });
  q.restaurer(sauvegarde);
  assert.equal(q.E.vue, 'question');
  assert.equal(q.E.reponses[ids.kevin].txt, 'Paris');
  mock.timers.tick(24_000);
  assert.equal(q.E.vue, 'question');
  mock.timers.tick(1_000);
  assert.equal(q.E.vue, 'reponse');
});

test('recharger les questions en pleine partie garde la progression', () => {
  p.suivant();
  p.suivant();
  const nouveau = structuredClone(contenu);
  nouveau.manches[0].titre = 'Un (corrigé)';
  nouveau.manches = nouveau.manches.slice(0, 1);
  nouveau.code = '4';
  p.E.m = 1;
  p.remplacerContenu(nouveau);
  assert.equal(p.E.m, 0);
  assert.equal(p.vueTV().manche.titre, 'Un (corrigé)');
});

test('retirer un joueur et désigner Thomas à la main', () => {
  p.exclure(ids.thomas);
  assert.equal(p.E.thomas, null);
  p.designerThomas(ids.kevin);
  assert.equal(p.E.thomas, ids.kevin);
  p.designerThomas('inconnu');
  assert.equal(p.E.thomas, ids.kevin);
});

test('recommencer remet les scores à zéro et garde les joueurs', () => {
  p.suivant();
  p.joueur(ids.kevin).score = 1234;
  p.recommencer();
  assert.equal(p.E.vue, 'lobby');
  assert.equal(p.E.joueurs.length, 4);
  assert.equal(p.joueur(ids.kevin).score, 0);
  assert.equal(p.E.thomas, ids.thomas);
});

test('épreuve : la table désigne le champion, qui gagne les points', () => {
  const c = verifier({
    code: '1',
    manches: [{ titre: 'Épreuves', questions: [{ type: 'epreuve', question: 'La meilleure pub ?' }, { type: 'epreuve', question: 'La plus belle tour ?' }] }],
    finale: { prenom: 'Thomas', question: '?', reponses: ['x'] },
  });
  assert.deepEqual(c.erreurs, []);
  const e = new Partie({ contenu: c.contenu, maintenant: () => horloge });
  for (const [nom, id] of Object.entries(ids)) e.rejoindre(id, nom);
  e.suivant();
  e.suivant();
  e.suivant();
  assert.equal(e.cur().duree, 90);
  assert.ok(!e.vueJoueur(ids.lea).choix.some((x) => x.nom === 'lea'), 'pas de vote pour soi');
  assert.ok(e.repondre(ids.lea, 'lea').erreur);
  e.repondre(ids.kevin, 'lea');
  e.repondre(ids.thomas, 'lea');
  e.repondre(ids.lea, 'kevin');
  e.repondre(ids.mamie, 'kevin');
  e.reveler();
  assert.equal(e.E.reussi, true);
  assert.equal(e.joueur(ids.lea).dernier, 500, 'égalité : 1000 points partagés');
  assert.equal(e.joueur(ids.kevin).dernier, 500);
  assert.equal(e.joueur(ids.thomas).dernier, 0);
  assert.equal(e.vueJoueur(ids.lea).verdict.points, 500);
  e.suivant();
  e.repondre(ids.kevin, 'mamie');
  e.repondre(ids.lea, 'mamie');
  e.reveler();
  assert.equal(e.joueur(ids.mamie).dernier, 1000);
  assert.equal(e.joueur(ids.mamie).score, 1000);
});

const memoire = (mode, extra = {}) =>
  verifier({
    code: '1',
    manches: [{ titre: 'Mémoire', questions: [{ type: 'memoire', mode, question: 'Mémorisez !', photo: 'salon.jpg', affichage: 10, objets: ['sapin', ['chat', 'minou'], 'bougie', 'horloge'], ...extra }] }],
    finale: { prenom: 'Thomas', question: '?', reponses: ['x'] },
  }).contenu;

function partieMemoire(mode, extra) {
  const e = new Partie({ contenu: memoire(mode, extra), maintenant: () => horloge, aleatoire: () => 0.1 });
  for (const [nom, id] of Object.entries(ids)) e.rejoindre(id, nom);
  e.suivant();
  e.suivant();
  e.suivant();
  return e;
}

test('mémoire solo : un joueur tiré cherche les objets, les autres ont l\'image', () => {
  const e = partieMemoire('solo', { objectif: 3 });
  assert.equal(e.E.vue, 'tirage');
  const [elu] = e.E.mimeurs;
  const autre = Object.values(ids).find((id) => id !== elu);
  avancer(DUREE_TIRAGE);
  assert.equal(e.E.memo.phase, 'memo');
  assert.equal(e.vueTV().question.photo, 'salon.jpg', 'la télé montre l\'image pendant l\'affichage');
  assert.ok(e.repondre(elu, 'sapin').erreur, 'pas de réponse pendant l\'affichage');
  assert.equal(e.imageJoueur(elu), null, 'le joueur tiré n\'a jamais l\'image');
  assert.equal(e.imageJoueur(autre), 'salon.jpg');
  assert.equal(e.vueJoueur(autre).memo.image, true);
  assert.equal(e.vueJoueur(elu).memo.image, false);
  assert.ok(e.vueRegie().memo.objets.length === 4);
  avancer(10_000);
  assert.equal(e.E.memo.phase, 'jeu');
  assert.equal(e.vueTV().question.photo, undefined, 'l\'image disparaît de la télé');
  assert.ok(e.repondre(autre, 'sapin').erreur);
  assert.equal(e.repondre(elu, 'Un sapin').ok, true, 'l\'article est ignoré');
  assert.equal(e.repondre(elu, 'arbre de Noël').ok, false, 'pas dans la liste : refusé…');
  assert.equal(e.repondre(elu, 'sapin').deja, true);
  assert.equal(e.repondre(elu, 'minou').ok, true);
  assert.equal(e.accepterObjet('arbre de Noël').erreur, undefined, '…mais la régie peut l\'accepter');
  assert.equal(e.E.memo.fini, true, 'objectif atteint');
  avancer(3000);
  assert.equal(e.E.vue, 'reponse');
  assert.equal(e.E.reussi, true);
  assert.equal(e.joueur(elu).dernier, 300);
  assert.deepEqual(e.vueTV().memo.objets.map((o) => o.trouve), [true, true, false, false]);
});

test('mémoire élimination : chacun son tour, une erreur élimine, le dernier gagne', () => {
  const e = partieMemoire('elimination', { tour: 15 });
  assert.equal(e.E.vue, 'question');
  avancer(10_000);
  const M = e.E.memo;
  assert.equal(M.ordre.length, 4);
  const [a, b, c, d] = M.ordre;
  assert.equal(M.courant, a);
  assert.equal(e.vueJoueur(a).memo.monTour, true);
  assert.equal(e.vueJoueur(b).memo.monTour, false);
  assert.ok(e.repondre(b, 'sapin').erreur, 'pas son tour');
  assert.equal(e.repondre(a, 'sapin').ok, true);
  assert.equal(M.courant, b);
  assert.equal(e.repondre(b, 'sapin').deja, true, 'déjà cité : éliminé');
  assert.deepEqual(M.vivants, [a, c, d]);
  assert.equal(e.vueJoueur(b).memo.moiElimine, true);
  e.repecher(); // la régie repêche b : « sapin » compte quand même
  assert.deepEqual(M.vivants, [a, b, c, d]);
  assert.equal(M.courant, c);
  avancer(15_000); // c ne répond pas : éliminé
  assert.equal(M.courant, d);
  e.repondre(d, 'télévision'); // d se trompe
  assert.equal(M.courant, a);
  e.repondre(a, 'chat');
  e.repondre(b, 'licorne');
  assert.deepEqual(M.vivants, [a]);
  assert.equal(M.fini, true);
  avancer(3000);
  assert.equal(e.E.vue, 'reponse');
  assert.deepEqual(e.E.memo.gagnants, [a]);
  assert.equal(e.joueur(a).dernier, 200 + 500);
  assert.equal(e.joueur(b).dernier, 100);
  assert.equal(e.E.reussi, true, '3 objets cités, objectif 2');
});

test('mémoire : un serveur redémarré reprend le tour en cours', () => {
  const e = partieMemoire('elimination');
  avancer(10_000);
  const courant = e.E.memo.courant;
  const sauvegarde = JSON.parse(JSON.stringify(e.exporter()));
  mock.timers.reset();
  mock.timers.enable({ apis: ['setTimeout'] });
  const f = new Partie({ contenu: memoire('elimination'), maintenant: () => horloge });
  f.restaurer(sauvegarde);
  avancer(20_000);
  assert.ok(f.E.memo.elimines.some((x) => x.id === courant));
});

test('indices progressifs : un indice toutes les 15 s, moins de points à chaque indice', () => {
  const c = verifier({
    code: '1',
    manches: [{ titre: 'Films', questions: [{ question: 'Quel film ?', photo: 'film.jpeg', indices: ['Une île', 'Un verre d\'eau', 'Un 4x4'], reponses: ['Jurassic Park'], contient: ['jurassic'] }] }],
    finale: { prenom: 'Thomas', question: '?', reponses: ['x'] },
  });
  assert.deepEqual(c.erreurs, []);
  const e = new Partie({ contenu: c.contenu, maintenant: () => horloge });
  for (const [nom, id] of Object.entries(ids)) e.rejoindre(id, nom);
  e.suivant();
  e.suivant();
  e.suivant();
  assert.equal(e.cur().duree, 60, 'durée par défaut : image seule + 3 indices de 15 s');
  assert.deepEqual(e.vueTV().question.indices, ['Une île', 'Un verre d\'eau', 'Un 4x4']);
  assert.equal(e.vueJoueur(ids.lea).question.nbIndices, 3);
  assert.equal(e.vueJoueur(ids.lea).question.indices, undefined, 'les indices ne vont pas sur les téléphones');
  avancer(10_000);
  e.repondre(ids.kevin, 'Jurassic Park'); // image seule
  avancer(10_000);
  e.repondre(ids.lea, 'jurassic world'); // 1 indice
  avancer(26_000);
  e.repondre(ids.mamie, 'Jurassik park'); // 3 indices
  e.repondre(ids.thomas, 'Les dents de la mer');
  e.reveler();
  assert.equal(e.joueur(ids.kevin).dernier, 1000);
  assert.equal(e.joueur(ids.lea).dernier, 850);
  assert.equal(e.joueur(ids.mamie).dernier, 550);
  assert.equal(e.joueur(ids.thomas).dernier, 0);
});
