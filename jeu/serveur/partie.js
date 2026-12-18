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
/** Points du champion d'une épreuve, partagés en cas d'égalité. */
export const PRIX_EPREUVE = 1000;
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
    if (Q.type === 'nom') E.choix = this.melange(Q.choix ?? [...new Set([Q.bonne, ...E.joueurs.map((j) => j.nom)])]);
    if (['vote', 'epreuve'].includes(Q.type)) E.choix = E.joueurs.map((j) => j.nom);
    if (Q.type === 'defi') {
      E.mimeurs = this.melange(E.joueurs.filter((j) => this.estConnecte(j.id)).map((j) => j.id)).slice(0, Q.joueurs);
      if (!E.mimeurs.length) E.mimeurs = this.melange(E.joueurs.map((j) => j.id)).slice(0, Q.joueurs);
      this.aller('tirage');
      E.fin = this.maintenant() + DUREE_TIRAGE;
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
    E.fin = E.debut + Q.duree * 1000;
    this.armer(Q.duree * 1000, () => this.reveler());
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
    for (const j of E.joueurs) {
      const g = E.reponses[j.id];
      let p = 0;
      if (Q.type === 'defi') {
        if (E.trouve) {
          if (j.id === E.trouve.id) p = 800;
          if (E.mimeurs.includes(j.id)) p = 500;
        }
      } else if (Q.type === 'vote') p = g ? 200 : 0;
      else if (Q.type === 'epreuve') p = champions.includes(j.nom) ? Math.round(PRIX_EPREUVE / champions.length) : 0;
      else if (g?.ok) p = Math.round(1000 * (1 - Math.min(g.t, Q.duree) / Q.duree / 4));
      const base = E.base[j.id] ?? j.score - j.dernier;
      j.dernier = p;
      j.score = base + p;
    }
    if (Q.type === 'defi') return Boolean(E.trouve);
    if (['vote', 'epreuve'].includes(Q.type)) return true;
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
    if (this.E.vue === 'question') {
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
      };
      v.mimeurs = E.mimeurs;
      v.fin = E.fin;
      v.debut = E.debut;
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
      v.question = { type: Q.type, emoji: Q.emoji, aide: Q.aide, duree: Q.duree };
      v.fin = E.fin;
      v.mimeur = E.mimeurs.includes(id);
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
          ok: Q.type === 'defi' ? p > 0 : ['vote', 'epreuve'].includes(Q.type) ? Boolean(g) || p > 0 : Boolean(g?.ok),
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
