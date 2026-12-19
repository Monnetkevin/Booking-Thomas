// Déroulé d'une partie : salle d'attente, manches, questions, révélations, bilans, podium et finale.
// Tout se décide ici, côté serveur (chronos, points, réussites) ; la télé, les téléphones et la
// régie ne font qu'afficher la vue qui leur est destinée.

import { juste, norm } from './correction.js';
import { verifierEmpreinte } from './contenu.js';

export const AVATARS = ['🎅', '🦌', '⛄', '🍾', '🧦', '🎁', '🍪', '🐶', '🐧', '🦊', '🌟', '🍷'];
export const BUGS = [
  'Erreur 404 : cerveau introuvable',
  'Erreur 418 : je suis une théière',
  'Timeout : ta réponse est partie chercher du pain',
  'Mise à jour du cerveau… 3 %',
  'Erreur 500 : trop de bûche dans le processeur',
  'Connexion perdue avec le bon sens',
];
/** Durée de l'animation du tirage au sort sur la télé, avant le début du défi. */
export const DUREE_TIRAGE = 5500;
const DELAI_TOUS_REPONDU = 800;
/** Mémoire : points par objet cité, bonus du dernier joueur en lice, pause avant la révélation. */
export const PRIX_OBJET = 100;
export const PRIX_SURVIVANT = 500;
const DELAI_FIN_MEMOIRE = 3000;
/** Points du champion d'une épreuve, partagés en cas d'égalité. */
export const PRIX_EPREUVE = 1000;
/** Indices progressifs : points perdus pour chaque indice déjà affiché quand on répond. */
export const MALUS_INDICE = 150;
const DELAI_TROUVE = 1200;
const ESSAIS_FINALE = { nombre: 5, fenetre: 60_000 };
const NOM_MAX = 16;

const etatNeuf = () => ({
  vue: 'lobby',
  etape: 0, // change à chaque nouvel écran : les clients savent quand rejouer les animations
  m: 0,
  q: 0,
  res: [],
  ratt: false,
  rattI: 0, // question de rattrapage suivante (sur toute la partie)
  rattEssais: 0, // rattrapages déjà tentés dans la manche en cours
  rattOk: null,
  code: 0,
  gagne: false,
  genereux: false,
  nouveau: false,
  joueurs: [],
  reponses: {},
  base: {},
  presents: [],
  choix: [],
  mimeurs: [],
  trouve: null,
  reussi: null,
  debut: 0,
  fin: 0,
  thomas: null,
  finaleOk: false,
  finaleEssais: [],
});

/** Nombre d'indices affichés t secondes après le début : l'image seule, puis un indice à chaque pas. */
export function indicesVisibles(Q, t) {
  if (!Q.indices) return 0;
  const pas = Q.duree / (Q.indices.length + 1);
  return Math.min(Q.indices.length, Math.floor(Math.max(0, t) / pas));
}

export class Partie {
  /**
   * @param {object} o
   * @param {object} o.contenu contenu vérifié (voir contenu.js)
   * @param {() => number} [o.maintenant]
   * @param {(id: string) => boolean} [o.estConnecte]
   * @param {() => void} [o.surChangement] appelé après chaque modification de l'état
   * @param {() => number} [o.aleatoire]
   * @param {string} [o.lienFinal] adresse ouverte par Thomas à la fin (avec le code de la surprise)
   */
  constructor({ contenu, maintenant = Date.now, estConnecte = () => true, surChangement = () => {}, aleatoire = Math.random, lienFinal = '' }) {
    this.contenu = contenu;
    this.maintenant = maintenant;
    this.estConnecte = estConnecte;
    this.surChangement = surChangement;
    this.aleatoire = aleatoire;
    this.lienFinal = lienFinal;
    this.minuteur = null;
    this.E = etatNeuf();
  }

  // ---------- Outils ----------

  get C() {
    return this.contenu;
  }
  get nbManches() {
    return this.C.manches.length;
  }
  manche() {
    return this.C.manches[Math.min(this.E.m, this.nbManches - 1)];
  }
  cur() {
    const E = this.E;
    if (E.ratt) return this.C.rattrapage[E.rattI % this.C.rattrapage.length];
    return this.manche().questions[Math.min(E.q, this.manche().questions.length - 1)];
  }
  seuil() {
    return Math.ceil(this.manche().questions.length * this.C.seuil);
  }
  joueur(id) {
    return this.E.joueurs.find((j) => j.id === id);
  }
  tri() {
    return [...this.E.joueurs].sort((a, b) => b.score - a.score);
  }
  rang(id) {
    return this.tri().findIndex((j) => j.id === id) + 1;
  }
  melange(a) {
    const r = [...a];
    for (let i = r.length - 1; i > 0; i--) {
      const k = Math.floor(this.aleatoire() * (i + 1));
      [r[i], r[k]] = [r[k], r[i]];
    }
    return r;
  }
  changer() {
    this.surChangement();
  }
  armer(ms, fn) {
    clearTimeout(this.minuteur);
    this.minuteur = ms === null ? null : setTimeout(fn, Math.max(0, ms));
    this.minuteur?.unref?.();
  }
  aller(vue) {
    this.E.vue = vue;
    this.E.etape++;
    this.armer(null);
  }

  // ---------- Joueurs ----------

  /** Inscription ou retour d'un téléphone. Renvoie le joueur, ou { erreur }. */
  rejoindre(id, nom, av) {
    if (typeof id !== 'string' || !/^[\w-]{8,64}$/.test(id)) return { erreur: 'Identifiant invalide' };
    nom = String(nom ?? '').replace(/\s+/g, ' ').trim().slice(0, NOM_MAX);
    if (!norm(nom)) return { erreur: 'Écris ton prénom' };
    av = AVATARS.includes(av) ? av : AVATARS[this.E.joueurs.length % AVATARS.length];
    let j = this.joueur(id);
    const pris = (n) => this.E.joueurs.some((x) => x.id !== id && norm(x.nom) === norm(n));
    let unique = nom;
    for (let k = 2; pris(unique); k++) unique = `${nom.slice(0, NOM_MAX - 2)} ${k}`;
    if (j) {
      j.nom = unique;
      j.av = av;
    } else {
      j = { id, nom: unique, av, score: 0, dernier: 0 };
      this.E.joueurs.push(j);
    }
    if (!this.E.thomas && this.C.finale && norm(j.nom) === norm(this.C.finale.prenom)) this.E.thomas = id;
    this.changer();
    return j;
  }

  exclure(id) {
    const E = this.E;
    E.joueurs = E.joueurs.filter((j) => j.id !== id);
    delete E.reponses[id];
    E.presents = E.presents.filter((x) => x !== id);
    if (E.thomas === id) E.thomas = null;
    if (E.vue === 'question' && E.mimeurs.includes(id)) E.mimeurs = E.mimeurs.filter((x) => x !== id);
    this.changer();
  }

  designerThomas(id) {
    if (!this.joueur(id)) return;
    this.E.thomas = id;
    this.changer();
  }

  // ---------- Questions ----------

  lancerQuestion() {
    const E = this.E;
    const Q = this.cur();
    E.reponses = {};
    E.trouve = null;
    E.reussi = null;
    E.mimeurs = [];
    E.base = Object.fromEntries(E.joueurs.map((j) => [j.id, j.score]));
    E.joueurs.forEach((j) => (j.dernier = 0));
    E.choix = [];
    E.memo = null;
    if (Q.type === 'nom') E.choix = this.melange(Q.choix ?? [...new Set([Q.bonne, ...E.joueurs.map((j) => j.nom)])]);
    if (['vote', 'epreuve'].includes(Q.type)) E.choix = E.joueurs.map((j) => j.nom);
    if (Q.type === 'defi' || (Q.type === 'memoire' && Q.mode === 'solo')) {
      E.mimeurs = this.melange(E.joueurs.filter((j) => this.estConnecte(j.id)).map((j) => j.id)).slice(0, Q.joueurs);
      if (!E.mimeurs.length) E.mimeurs = this.melange(E.joueurs.map((j) => j.id)).slice(0, Q.joueurs);
      this.aller('tirage');
      E.fin = this.maintenant() + DUREE_TIRAGE;
      E.dureeEtape = DUREE_TIRAGE / 1000;
      this.armer(DUREE_TIRAGE, () => {
        this.demarrer();
        this.changer();
      });
      return;
    }
    this.demarrer();
  }

  demarrer() {
    const E = this.E;
    const Q = this.cur();
    this.aller('question');
    E.presents = E.joueurs.filter((j) => this.estConnecte(j.id)).map((j) => j.id);
    E.debut = this.maintenant();
    if (Q.type === 'memoire') return this.demarrerMemoire();
    E.fin = E.debut + Q.duree * 1000;
    E.dureeEtape = Q.duree;
    this.armer(Q.duree * 1000, () => this.reveler());
  }

  // ---------- Mémoire : une image affichée un temps, puis des objets à citer ----------

  /** Chrono de l'étape en cours (affichage, recherche ou tour d'un joueur). */
  echeance(secondes, fn) {
    this.E.fin = this.maintenant() + secondes * 1000;
    this.E.dureeEtape = secondes;
    this.armer(secondes * 1000, () => {
      fn();
      this.changer();
    });
  }

  demarrerMemoire() {
    const Q = this.cur();
    this.E.memo = { phase: 'memo', trouves: [], refus: [], ordre: [], vivants: [], courant: null, elimines: [], gagnants: [], repechable: null, tour: 0, fini: false };
    this.echeance(Q.affichage, () => this.passerJeu());
  }

  passerJeu() {
    const E = this.E;
    const Q = this.cur();
    const M = E.memo;
    M.phase = 'jeu';
    if (Q.mode === 'solo') return this.echeance(Q.duree, () => this.reveler());
    const presents = E.presents.filter((id) => this.joueur(id));
    M.ordre = this.melange(presents.length ? presents : E.joueurs.map((j) => j.id));
    M.vivants = [...M.ordre];
    if (!M.ordre.length) return this.reveler();
    this.lancerTour(M.ordre[0]);
  }

  lancerTour(id) {
    const M = this.E.memo;
    M.courant = id;
    M.tour++;
    this.echeance(this.cur().tour, () => this.eliminer(id, null));
  }

  /** Objet de l'image correspondant au texte : { k } s'il est nouveau, { deja } s'il a déjà été cité. */
  chercherObjet(txt) {
    const Q = this.cur();
    const M = this.E.memo;
    const pris = new Set(M.trouves.map((t) => t.k));
    let deja = false;
    for (const [k, o] of Q.objets.entries()) {
      if (!juste(o, txt)) continue;
      if (!pris.has(k)) return { k };
      deja = true;
    }
    if (M.trouves.some((t) => t.k === null && norm(t.txt) === norm(txt))) deja = true;
    return { k: -1, deja };
  }

  termineMemoire() {
    const Q = this.cur();
    const M = this.E.memo;
    if (M.trouves.filter((t) => t.k !== null).length >= Q.objets.length) return true;
    if (Q.mode === 'solo') return M.trouves.length >= Q.objectif;
    return M.vivants.length === 0 || (M.ordre.length > 1 && M.vivants.length === 1);
  }

  finirMemoire() {
    this.E.memo.fini = true;
    this.E.memo.courant = null;
    this.echeance(DELAI_FIN_MEMOIRE / 1000, () => this.reveler());
  }

  apresTour(id) {
    const M = this.E.memo;
    if (this.termineMemoire()) return this.finirMemoire();
    const pos = M.ordre.indexOf(id);
    for (let i = 1; i <= M.ordre.length; i++) {
      const c = M.ordre[(pos + i) % M.ordre.length];
      if (M.vivants.includes(c)) return this.lancerTour(c);
    }
    this.finirMemoire();
  }

  eliminer(id, txt) {
    const M = this.E.memo;
    M.vivants = M.vivants.filter((x) => x !== id);
    M.elimines.push({ id, txt });
    M.repechable = { id, txt };
    this.apresTour(id);
  }

  repondreMemoire(id, valeur) {
    const Q = this.cur();
    const M = this.E.memo;
    const txt = String(valeur ?? '').trim().slice(0, 60);
    if (!txt) return { erreur: 'Réponse vide' };
    if (M.phase !== 'jeu' || M.fini) return { erreur: 'Attends ton tour !' };
    const { k, deja } = this.chercherObjet(txt);
    if (Q.mode === 'solo') {
      if (id !== this.E.mimeurs[0]) return { erreur: 'Ce n\'est pas à toi de répondre' };
      if (k >= 0) {
        M.trouves.push({ k, txt, id });
        if (this.termineMemoire()) this.finirMemoire();
      } else if (!deja && !M.refus.includes(txt)) M.refus.push(txt);
      this.changer();
      return { ok: k >= 0, deja, txt };
    }
    if (id !== M.courant) return { erreur: 'Ce n\'est pas ton tour' };
    if (k >= 0) {
      M.trouves.push({ k, txt, id });
      M.repechable = null;
      this.apresTour(id);
    } else this.eliminer(id, deja ? `${txt} (déjà cité)` : txt);
    this.changer();
    return { ok: k >= 0, deja, txt };
  }

  /** Régie, mode élimination : le dernier joueur éliminé l'a été à tort, sa réponse compte. */
  repecher() {
    const E = this.E;
    const M = E.memo;
    if (E.vue !== 'question' || !M?.repechable) return { erreur: 'Personne à repêcher' };
    const { id, txt } = M.repechable;
    M.repechable = null;
    M.vivants = M.ordre.filter((x) => x === id || M.vivants.includes(x));
    M.elimines = M.elimines.filter((e) => e.id !== id);
    if (txt) M.trouves.push({ k: null, txt: txt.replace(/ \(déjà cité\)$/, ''), id });
    if (M.fini) {
      M.fini = false;
      this.apresTour(id);
    }
    this.changer();
    return {};
  }

  /** Régie, mode solo : une proposition refusée par la correction automatique est acceptée. */
  accepterObjet(txt) {
    const E = this.E;
    const M = E.memo;
    if (E.vue !== 'question' || !M?.refus.includes(txt)) return { erreur: 'Proposition introuvable' };
    M.refus = M.refus.filter((r) => r !== txt);
    M.trouves.push({ k: null, txt, id: E.mimeurs[0] });
    if (!M.fini && this.termineMemoire()) this.finirMemoire();
    this.changer();
    return {};
  }

  /** Mode solo : les autres joueurs suivent avec l'image sur leur téléphone (pas le joueur tiré). */
  imageJoueur(id) {
    const E = this.E;
    if (!['question', 'reponse'].includes(E.vue) || !this.joueur(id)) return null;
    const Q = this.cur();
    if (Q.type !== 'memoire' || Q.mode !== 'solo' || E.mimeurs.includes(id)) return null;
    return Q.photo;
  }

  vueMemoire(cible) {
    const E = this.E;
    const Q = this.cur();
    const M = E.memo;
    if (!M) return null;
    const nom = (t) => (t.k !== null ? Q.objets[t.k].nom : t.txt);
    const v = {
      mode: Q.mode,
      phase: E.vue === 'reponse' ? 'fin' : M.phase,
      objectif: Q.objectif,
      nbObjets: Q.objets.length,
      trouves: M.trouves.map((t) => ({ nom: nom(t), id: t.id })),
      courant: M.courant,
      ordre: M.ordre,
      vivants: M.vivants,
      elimines: M.elimines,
      gagnants: M.gagnants,
      fini: M.fini,
      tour: M.tour,
    };
    if (E.vue === 'reponse' || cible === 'regie') v.objets = Q.objets.map((o, k) => ({ nom: o.nom, trouve: M.trouves.some((t) => t.k === k) }));
    if (cible === 'regie') Object.assign(v, { refus: M.refus, repechable: M.repechable, variantes: Q.objets.map((o) => o.reponses) });
    return v;
  }

  /** Joueurs dont on attend une réponse : présents au début, ou arrivés depuis et ayant répondu. */
  attendus() {
    const E = this.E;
    const ids = new Set([...E.presents, ...Object.keys(E.reponses)]);
    return [...ids].filter((id) => this.joueur(id) && !E.mimeurs.includes(id));
  }

  /** Réponse d'un téléphone. Renvoie { ok } pour un essai de défi, sinon { recu }. */
  repondre(id, valeur) {
    const E = this.E;
    const j = this.joueur(id);
    if (!j || E.vue !== 'question') return { erreur: 'Pas de question en cours' };
    const Q = this.cur();
    if (Q.type === 'memoire') return E.memo ? this.repondreMemoire(id, valeur) : { erreur: 'Pas encore !' };
    const t = (this.maintenant() - E.debut) / 1000;
    if (Q.type === 'defi') {
      if (E.mimeurs.includes(id)) return { erreur: 'C\'est toi qui fais deviner !' };
      if (E.trouve) return { erreur: 'Déjà trouvé !' };
      const txt = String(valeur ?? '').trim().slice(0, 80);
      if (!txt) return { erreur: 'Proposition vide' };
      const g = (E.reponses[id] ??= { txt: '', t, ok: false, essais: 0 });
      g.essais++;
      g.txt = txt;
      g.t = t;
      const ok = juste(Q, txt);
      if (ok) {
        g.ok = true;
        E.trouve = { id, txt, t };
        this.armer(DELAI_TROUVE, () => this.reveler());
      }
      this.changer();
      return { ok, txt };
    }
    if (E.reponses[id]) return { erreur: 'Tu as déjà répondu' };
    let txt;
    let ok;
    if (Q.type === 'texte') {
      txt = String(valeur ?? '').trim().slice(0, 80);
      if (!txt) return { erreur: 'Réponse vide' };
      ok = juste(Q, txt);
    } else if (Q.type === 'vf') {
      if (typeof valeur !== 'boolean') return { erreur: 'Vrai ou faux ?' };
      txt = valeur ? 'Vrai' : 'Faux';
      ok = valeur === Q.bonne;
    } else {
      if (!E.choix.includes(valeur)) return { erreur: 'Choix inconnu' };
      if (Q.type === 'epreuve' && valeur === j.nom) return { erreur: 'Pas de vote pour toi-même !' };
      txt = valeur;
      ok = ['vote', 'epreuve'].includes(Q.type) || norm(valeur) === norm(Q.bonne);
    }
    E.reponses[id] = { txt, t, ok, auto: ok };
    const attendus = this.attendus();
    if (attendus.every((x) => E.reponses[x])) this.armer(DELAI_TOUS_REPONDU, () => this.reveler());
    this.changer();
    return { recu: true, txt };
  }

  /** Points de la question, recalculés à chaque correction de la régie. Renvoie la réussite. */
  noter() {
    const E = this.E;
    const Q = this.cur();
    const champions = Q.type === 'epreuve' ? this.champions() : [];
    const M = Q.type === 'memoire' ? E.memo : null;
    for (const j of E.joueurs) {
      const g = E.reponses[j.id];
      let p = 0;
      if (Q.type === 'defi') {
        if (E.trouve) {
          if (j.id === E.trouve.id) p = 800;
          if (E.mimeurs.includes(j.id)) p = 500;
        }
      } else if (Q.type === 'vote') p = g ? 200 : 0;
      else if (M) p = M.trouves.filter((t) => t.id === j.id).length * PRIX_OBJET + (M.gagnants.includes(j.id) ? PRIX_SURVIVANT : 0);
      else if (Q.type === 'epreuve') p = champions.includes(j.nom) ? Math.round(PRIX_EPREUVE / champions.length) : 0;
      else if (g?.ok && Q.indices) p = 1000 - MALUS_INDICE * indicesVisibles(Q, g.t);
      else if (g?.ok) p = Math.round(1000 * (1 - Math.min(g.t, Q.duree) / Q.duree / 4));
      const base = E.base[j.id] ?? j.score - j.dernier;
      j.dernier = p;
      j.score = base + p;
    }
    if (Q.type === 'defi') return Boolean(E.trouve);
    if (['vote', 'epreuve'].includes(Q.type)) return true;
    if (M) return M.trouves.length >= Q.objectif;
    const nb = Object.values(E.reponses).filter((g) => g.ok).length;
    return nb > 0 && nb * 2 >= Math.max(1, this.attendus().length);
  }

  /** Épreuve : prénoms les plus votés par la table (plusieurs en cas d'égalité). */
  champions() {
    const t = {};
    for (const g of Object.values(this.E.reponses)) t[g.txt] = (t[g.txt] ?? 0) + 1;
    const max = Math.max(0, ...Object.values(t));
    return max ? Object.keys(t).filter((n) => t[n] === max) : [];
  }

  reveler() {
    if (!['question', 'tirage'].includes(this.E.vue)) return;
    const M = this.E.memo;
    if (M && this.cur().mode === 'elimination' && M.ordre.length > 1 && M.vivants.length) M.gagnants = [...M.vivants];
    if (M) M.courant = null;
    this.aller('reponse');
    this.E.reussi = this.noter();
    this.changer();
  }

  /** Régie : accepte ou refuse une réponse après la révélation. */
  basculer(id) {
    const E = this.E;
    const g = E.reponses[id];
    if (E.vue !== 'reponse' || !g || !['texte', 'nom'].includes(this.cur().type)) return;
    g.ok = !g.ok;
    E.reussi = this.noter();
    this.changer();
  }

  // ---------- Manches ----------

  bilan() {
    const E = this.E;
    const nb = E.res.filter(Boolean).length;
    const sansRattrapage = !this.C.rattrapage.length;
    E.genereux = (E.ratt && !E.rattOk && E.rattEssais >= 2) || (!E.ratt && nb < this.seuil() && sansRattrapage);
    E.gagne = E.ratt ? Boolean(E.rattOk) || E.genereux : nb >= this.seuil() || E.genereux;
    E.nouveau = E.gagne && E.code === E.m;
    if (E.nouveau) E.code++;
    this.aller('bilan');
  }

  /** Le bouton unique de la régie : passe à l'écran suivant. */
  suivant() {
    const E = this.E;
    const derniereManche = E.m >= this.nbManches - 1;
    switch (E.vue) {
      case 'lobby':
        if (!E.joueurs.length) return { erreur: 'Personne n\'a encore rejoint la partie' };
        this.aller('histoire');
        break;
      case 'histoire':
        E.m = 0;
        this.ouvrirManche();
        break;
      case 'manche':
        this.lancerQuestion();
        break;
      case 'tirage':
        this.demarrer();
        break;
      case 'question':
        this.reveler();
        return {};
      case 'reponse':
        if (E.ratt) {
          E.rattOk = E.reussi;
          this.bilan();
        } else {
          E.res.push(E.reussi);
          if (E.q < this.manche().questions.length - 1) {
            E.q++;
            this.lancerQuestion();
          } else this.bilan();
        }
        break;
      case 'bilan':
        if (E.gagne) this.aller('classement');
        else {
          if (E.ratt) E.rattI++;
          E.ratt = true;
          E.rattEssais++;
          this.lancerQuestion();
        }
        break;
      case 'classement':
        if (!derniereManche) {
          E.m++;
          this.ouvrirManche();
        } else this.aller('podium');
        break;
      case 'podium':
        E.code = this.C.code.length;
        this.aller('finale');
        break;
      case 'finale':
        this.aller('ouvert');
        break;
      default:
        return { erreur: 'La partie est terminée' };
    }
    this.changer();
    return {};
  }

  ouvrirManche() {
    const E = this.E;
    E.q = 0;
    E.res = [];
    if (E.ratt) E.rattI++;
    E.ratt = false;
    E.rattOk = null;
    E.rattEssais = 0;
    this.aller('manche');
  }

  recommencer() {
    const joueurs = this.E.joueurs.map((j) => ({ ...j, score: 0, dernier: 0 }));
    const thomas = this.E.thomas;
    const etape = this.E.etape;
    this.armer(null);
    this.E = { ...etatNeuf(), joueurs, thomas, etape: etape + 1 };
    this.changer();
  }

  // ---------- Finale ----------

  repondreFinale(id, valeur) {
    const E = this.E;
    if (E.vue !== 'finale' || id !== E.thomas) return { erreur: 'Ce n\'est pas à toi !' };
    if (E.finaleOk) return { ok: true };
    const t = this.maintenant();
    E.finaleEssais = E.finaleEssais.filter((x) => t - x < ESSAIS_FINALE.fenetre);
    if (E.finaleEssais.length >= ESSAIS_FINALE.nombre) {
      return { ok: false, attente: Math.ceil((ESSAIS_FINALE.fenetre - (t - E.finaleEssais[0])) / 1000) };
    }
    E.finaleEssais.push(t);
    const F = this.C.finale;
    const txt = String(valeur ?? '').slice(0, 120);
    const ok = juste(F, txt) || (F.empreinte ? verifierEmpreinte(F.empreinte, txt) : false);
    if (ok) E.finaleOk = true;
    this.changer();
    return { ok };
  }

  ouvrir(id) {
    if (this.E.vue !== 'finale' || id !== this.E.thomas || !this.E.finaleOk) return { erreur: 'Pas encore !' };
    this.aller('ouvert');
    this.changer();
    return {};
  }

  // ---------- Contenu et sauvegarde ----------

  /** Nouveau fichier de questions pendant la partie : les questions déjà passées ne changent pas. */
  remplacerContenu(contenu) {
    this.contenu = contenu;
    const E = this.E;
    E.m = Math.min(E.m, contenu.manches.length - 1);
    E.q = Math.min(E.q, this.manche().questions.length - 1);
    E.code = Math.min(E.code, contenu.code.length);
    if (!E.thomas) {
      const t = E.joueurs.find((j) => norm(j.nom) === norm(contenu.finale.prenom));
      if (t) E.thomas = t.id;
    }
    this.changer();
  }

  exporter() {
    return this.E;
  }

  /** Reprise après un redémarrage du serveur : les chronos en cours repartent là où ils en étaient. */
  restaurer(E) {
    this.E = { ...etatNeuf(), ...E };
    this.E.m = Math.min(this.E.m, this.nbManches - 1);
    const reste = this.E.fin - this.maintenant();
    if (this.E.vue === 'tirage') this.armer(reste, () => {
      this.demarrer();
      this.changer();
    });
    const M = this.E.memo;
    if (this.E.vue === 'question' && M && this.cur().type === 'memoire') {
      const suite = M.fini ? () => this.reveler() : M.phase === 'memo' ? () => this.passerJeu() : this.cur().mode === 'solo' ? () => this.reveler() : () => this.eliminer(M.courant, null);
      this.armer(reste, () => {
        suite();
        this.changer();
      });
    } else if (this.E.vue === 'question') {
      if (this.E.trouve) this.armer(0, () => this.reveler());
      else this.armer(reste, () => this.reveler());
    }
  }

  // ---------- Vues ----------

  /** Ce qui s'affiche sur la télé : jamais la bonne réponse avant la révélation, jamais le mot du défi. */
  vueTV() {
    const E = this.E;
    const C = this.C;
    const v = {
      vue: E.vue,
      etape: E.etape,
      titre: C.titre,
      chiffres: C.code.slice(0, E.code),
      nbChiffres: C.code.length,
      joueurs: E.joueurs.map((j) => ({ id: j.id, nom: j.nom, av: j.av, score: j.score, dernier: j.dernier, connecte: this.estConnecte(j.id) })),
      m: E.m,
      nbManches: this.nbManches,
    };
    const M = this.manche();
    if (['manche', 'bilan'].includes(E.vue) || ['tirage', 'question', 'reponse'].includes(E.vue)) {
      Object.assign(v, { manche: { titre: M.titre, sousTitre: M.sousTitre, nbQuestions: M.questions.length, seuil: this.seuil() }, q: E.q, ratt: E.ratt });
    }
    if (['tirage', 'question', 'reponse'].includes(E.vue)) {
      const Q = this.cur();
      v.question = {
        type: Q.type,
        question: Q.question,
        emoji: Q.emoji,
        son: Q.son,
        photo: Q.photo,
        video: Q.video,
        aide: Q.aide,
        duree: Q.duree,
        joueurs: Q.joueurs,
        indices: Q.indices,
      };
      v.mimeurs = E.mimeurs;
      v.fin = E.fin;
      v.debut = E.debut;
      v.dureeEtape = E.dureeEtape;
      if (Q.type === 'memoire') {
        v.memo = this.vueMemoire('tv');
        // L'image disparaît de la télé pendant qu'on cite les objets
        if (v.memo?.phase === 'jeu') delete v.question.photo;
      }
      v.nbReponses = Q.type === 'defi' ? Object.values(E.reponses).reduce((a, g) => a + g.essais, 0) : Object.keys(E.reponses).length;
      v.nbAttendus = this.attendus().length;
    }
    if (E.vue === 'reponse') {
      const Q = this.cur();
      Object.assign(v.question, { affiche: Q.affiche, explication: Q.explication, mot: Q.mot, resultat: Q.resultat });
      v.reussi = E.reussi;
      v.trouve = E.trouve;
      v.reponses = Object.fromEntries(Object.entries(E.reponses).map(([id, g]) => [id, { txt: g.txt, ok: g.ok }]));
      v.nbJustes = Object.values(E.reponses).filter((g) => g.ok).length;
    }
    if (E.vue === 'bilan') Object.assign(v, { res: E.res, gagne: E.gagne, genereux: E.genereux, nouveau: E.nouveau, rattEssais: E.rattEssais });
    if (['finale', 'ouvert'].includes(E.vue)) {
      v.thomas = E.thomas;
      v.prenomFinale = C.finale.prenom;
      v.finaleOk = E.finaleOk;
      v.code = C.code;
    }
    return v;
  }

  /** Ce qui s'affiche sur le téléphone d'un joueur. */
  vueJoueur(id) {
    const E = this.E;
    const j = this.joueur(id);
    if (!j) return { vue: 'inscription', etape: E.etape, avatars: AVATARS, pris: E.joueurs.map((x) => x.av) };
    const v = {
      vue: E.vue,
      etape: E.etape,
      moi: { nom: j.nom, av: j.av, score: j.score, rang: this.rang(id), dernier: j.dernier },
      nbJoueurs: E.joueurs.length,
      avatars: AVATARS,
    };
    if (['manche', 'bilan'].includes(E.vue)) Object.assign(v, { m: E.m, manche: this.manche().titre, gagne: E.gagne, derniere: E.m >= this.nbManches - 1 });
    if (E.vue === 'classement') v.derniere = E.m >= this.nbManches - 1;
    if (['tirage', 'question', 'reponse'].includes(E.vue)) {
      const Q = this.cur();
      const g = E.reponses[id];
      v.question = { type: Q.type, emoji: Q.emoji, aide: Q.aide, duree: Q.duree, nbIndices: Q.indices?.length };
      v.fin = E.fin;
      v.dureeEtape = E.dureeEtape;
      v.mimeur = E.mimeurs.includes(id);
      if (Q.type === 'memoire' && E.memo) {
        v.memo = this.vueMemoire('joueur');
        v.memo.cle = [v.memo.phase, v.memo.courant, v.memo.trouves.length, v.memo.elimines.length, v.memo.fini].join(':');
        v.memo.image = Boolean(this.imageJoueur(id));
        v.memo.monTour = E.memo.courant === id;
        v.memo.moiElimine = E.memo.elimines.some((e) => e.id === id);
        v.memo.courantNom = this.joueur(E.memo.courant)?.nom;
        v.memo.trouves = v.memo.trouves.map(({ nom }) => ({ nom }));
        delete v.memo.ordre;
        delete v.memo.vivants;
        delete v.memo.elimines;
      }
      v.mimeurs = E.mimeurs.map((x) => this.joueur(x)?.nom).filter(Boolean);
      if (E.vue === 'question') {
        if (['vote', 'epreuve', 'nom'].includes(Q.type)) v.choix = E.choix.filter((n) => Q.type !== 'epreuve' || n !== j.nom).map((n) => ({ nom: n, av: E.joueurs.find((x) => x.nom === n)?.av }));
        if (v.mimeur) Object.assign(v.question, { mot: Q.mot, interdits: Q.interdits });
        v.reponse = Q.type === 'defi' ? null : (g?.txt ?? null);
        v.essais = g?.essais ?? 0;
      }
      if (E.vue === 'reponse') {
        const p = j.dernier;
        v.verdict = {
          ok: Q.type === 'defi' || Q.type === 'memoire' ? p > 0 : ['vote', 'epreuve'].includes(Q.type) ? Boolean(g) || p > 0 : Boolean(g?.ok),
          repondu: Boolean(g),
          points: p,
          bug: BUGS[(E.etape * 7) % BUGS.length],
        };
      }
    }
    if (['finale', 'ouvert'].includes(E.vue)) {
      v.thomas = E.thomas === id;
      if (v.thomas) {
        v.finale = { question: this.C.finale.question, aide: this.C.finale.aide, ok: E.finaleOk };
        if (E.vue === 'ouvert' || E.finaleOk) v.lien = this.lienFinal;
      }
    }
    return v;
  }

  /** Ce qui s'affiche sur la régie : tout, y compris les bonnes réponses. */
  vueRegie() {
    const E = this.E;
    const v = this.vueTV();
    v.libelle = this.libelleSuivant();
    v.thomas = E.thomas;
    v.prenomFinale = this.C.finale.prenom;
    if (['tirage', 'question', 'reponse'].includes(E.vue)) {
      const Q = this.cur();
      v.question = { ...Q };
      v.reponses = Object.fromEntries(Object.entries(E.reponses).map(([id, g]) => [id, { txt: g.txt, ok: g.ok, auto: g.auto, essais: g.essais }]));
      v.reussi = E.reussi;
      v.trouve = E.trouve;
      if (Q.type === 'memoire') v.memo = this.vueMemoire('regie');
    }
    v.plan = this.C.manches.map((M) => ({ titre: M.titre, nb: M.questions.length }));
    v.res = E.res;
    return v;
  }

  libelleSuivant() {
    const E = this.E;
    const derniere = E.m >= this.nbManches - 1;
    switch (E.vue) {
      case 'lobby':
        return 'Lancer la partie';
      case 'histoire':
        return 'Manche 1';
      case 'manche':
        return 'Première question';
      case 'tirage':
        return 'Passer le tirage';
      case 'question':
        return 'Afficher la réponse';
      case 'reponse':
        return E.ratt || E.q >= this.manche().questions.length - 1 ? 'Bilan de la manche' : 'Question suivante';
      case 'bilan':
        return E.gagne ? 'Classement' : 'Question de rattrapage';
      case 'classement':
        return derniere ? 'Podium' : `Manche ${E.m + 2}`;
      case 'podium':
        return 'La serrure de Thomas';
      case 'finale':
        return 'Ouvrir la boîte (secours)';
      default:
        return 'Partie terminée';
    }
  }
}
