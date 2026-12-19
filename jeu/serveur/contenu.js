// Lecture et vérification du fichier de questions (questions.json). Le fichier est écrit à la main,
// parfois au dernier moment : chaque erreur est signalée avec son emplacement exact, et un fichier
// invalide ne remplace jamais le contenu déjà chargé.

import { readFile, access } from 'node:fs/promises';
import { join } from 'node:path';
import { scryptSync, timingSafeEqual } from 'node:crypto';
import { norm } from './correction.js';

export const TYPES = ['texte', 'vf', 'vote', 'epreuve', 'nom', 'defi', 'memoire'];
/** Indices progressifs : nombre maximal et rythme par défaut. */
export const MAX_INDICES = 5;
export const SECONDES_PAR_INDICE = 15;

export const DUREES_PAR_DEFAUT = { texte: 35, vf: 15, vote: 20, epreuve: 90, nom: 20, defi: 60, memoire: 60 };
export const MODES_MEMOIRE = ['solo', 'elimination'];
/** Sons fabriqués par le navigateur de la télé : aucun fichier à fournir. */
export const SONS_SYNTHETIQUES = ['moteur', 'cloches', 'klaxon', 'bouchon'];

const texte = (v) => typeof v === 'string' && v.trim() !== '';
const liste = (v) => (Array.isArray(v) ? v : v === undefined || v === null ? [] : [v]);
const nomFichier = (v) => texte(v) && /^[\w.-]+(\/[\w.-]+)*$/.test(v) && !v.split('/').includes('..');

class Verif {
  erreurs = [];
  avertissements = [];
  medias = new Set();
  erreur(chemin, msg) {
    this.erreurs.push(`${chemin} : ${msg}`);
  }
  avert(chemin, msg) {
    this.avertissements.push(`${chemin} : ${msg}`);
  }
}

function media(v, chemin, cle, valeur) {
  if (valeur === undefined) return undefined;
  if (!nomFichier(valeur)) {
    v.erreur(`${chemin}.${cle}`, `nom de fichier invalide « ${valeur} » (lettres, chiffres, - _ . et / seulement)`);
    return undefined;
  }
  v.medias.add(valeur);
  return valeur;
}

function question(v, q, chemin, durees) {
  if (!q || typeof q !== 'object' || Array.isArray(q)) {
    v.erreur(chemin, 'une question doit être un objet { … }');
    return null;
  }
  const type = q.type ?? 'texte';
  if (!TYPES.includes(type)) {
    v.erreur(`${chemin}.type`, `« ${type} » inconnu (types possibles : ${TYPES.join(', ')})`);
    return null;
  }
  const Q = { type, question: '', reponses: [], contient: [] };
  if (!texte(q.question)) v.erreur(`${chemin}.question`, 'texte de la question manquant');
  else Q.question = q.question.trim();

  for (const cle of ['aide', 'explication', 'emoji', 'affiche', 'resultat']) {
    if (q[cle] !== undefined) {
      if (!texte(q[cle])) v.erreur(`${chemin}.${cle}`, 'doit être un texte non vide');
      else Q[cle] = q[cle].trim();
    }
  }
  if (q.duree !== undefined) {
    if (!Number.isInteger(q.duree) || q.duree < 5 || q.duree > 300) v.erreur(`${chemin}.duree`, 'nombre de secondes entre 5 et 300');
    else Q.duree = q.duree;
  }
  if (q.indices !== undefined) {
    const ind = liste(q.indices);
    if (type !== 'texte') v.erreur(`${chemin}.indices`, 'indices progressifs réservés aux questions « texte »');
    else if (!ind.length || ind.length > MAX_INDICES || ind.some((x) => !texte(x))) v.erreur(`${chemin}.indices`, `liste de 1 à ${MAX_INDICES} textes non vides`);
    else {
      Q.indices = ind.map((x) => x.trim());
      // Par défaut : l'image seule, puis un indice toutes les 15 s
      Q.duree ??= SECONDES_PAR_INDICE * (Q.indices.length + 1);
    }
  }
  Q.duree ??= durees[type];

  Q.photo = media(v, chemin, 'photo', q.photo);
  Q.video = media(v, chemin, 'video', q.video);
  if (q.son !== undefined) {
    if (SONS_SYNTHETIQUES.includes(q.son)) Q.son = q.son;
    else Q.son = media(v, chemin, 'son', q.son);
  }
  if (Q.photo && Q.video) v.avert(chemin, 'photo et vidéo à la fois : seule la vidéo est affichée');

  const reponses = liste(q.reponses);
  if (reponses.some((r) => !texte(r))) v.erreur(`${chemin}.reponses`, 'chaque réponse doit être un texte non vide');
  Q.reponses = [...new Set(reponses.filter(texte).map(norm).filter(Boolean))];
  const contient = liste(q.contient);
  if (contient.some((r) => !texte(r))) v.erreur(`${chemin}.contient`, 'chaque mot-clé doit être un texte non vide');
  Q.contient = [...new Set(contient.filter(texte).map(norm).filter(Boolean))];
  if (Q.contient.some((c) => c.length < 3)) v.avert(`${chemin}.contient`, 'mot-clé de moins de 3 lettres : il risque d\'accepter n\'importe quoi');

  if (type === 'texte') {
    if (!Q.reponses.length && !Q.contient.length) v.erreur(`${chemin}.reponses`, 'au moins une réponse acceptée');
    Q.affiche ??= texte(reponses[0]) ? reponses[0].trim() : '';
  } else if (type === 'vf') {
    if (typeof q.bonne !== 'boolean') v.erreur(`${chemin}.bonne`, 'true (vrai) ou false (faux)');
    Q.bonne = q.bonne === true;
    Q.affiche ??= Q.bonne ? 'Vrai' : 'Faux';
  } else if (type === 'nom') {
    if (!texte(q.bonne)) v.erreur(`${chemin}.bonne`, 'prénom de la bonne réponse manquant');
    Q.bonne = texte(q.bonne) ? q.bonne.trim() : '';
    if (q.choix !== undefined) {
      const choix = liste(q.choix);
      if (!choix.length || choix.some((c) => !texte(c))) v.erreur(`${chemin}.choix`, 'liste de prénoms non vides');
      else Q.choix = [...new Set([Q.bonne, ...choix.map((c) => c.trim())])];
    }
    Q.affiche ??= Q.bonne;
  } else if (type === 'vote' || type === 'epreuve') {
    Q.resultat ??= '🏆';
  } else if (type === 'memoire') {
    if (!Q.photo) v.erreur(`${chemin}.photo`, 'image à mémoriser manquante (fichier du dossier medias)');
    Q.mode = q.mode ?? 'elimination';
    if (!MODES_MEMOIRE.includes(Q.mode)) v.erreur(`${chemin}.mode`, '« solo » (un joueur tiré au sort) ou « elimination » (chacun son tour)');
    const objets = liste(q.objets);
    if (!objets.length) v.erreur(`${chemin}.objets`, 'liste des objets de l\'image manquante');
    Q.objets = [];
    objets.forEach((o, k) => {
      const variantes = liste(o);
      if (!variantes.length || variantes.some((x) => !texte(x))) return v.erreur(`${chemin}.objets[${k}]`, 'un objet est un texte, ou une liste de variantes ["sapin", "arbre de Noël"]');
      Q.objets.push({ nom: variantes[0].trim(), reponses: [...new Set(variantes.map(norm).filter(Boolean))] });
    });
    const entier = (cle, min, max, defaut) => {
      if (q[cle] === undefined) return defaut;
      if (!Number.isInteger(q[cle]) || q[cle] < min || q[cle] > max) v.erreur(`${chemin}.${cle}`, `nombre entre ${min} et ${max}`);
      return q[cle];
    };
    Q.affichage = entier('affichage', 3, 120, 20);
    Q.objectif = Math.min(entier('objectif', 1, 100, Math.ceil(Q.objets.length / 2)), Math.max(1, Q.objets.length));
    Q.tour = entier('tour', 5, 120, 20);
    if (Q.mode === 'solo') Q.joueurs = 1;
    Q.aide ??= Q.mode === 'solo' ? 'Regarde bien l\'image : elle va disparaître !' : 'Mémorisez l\'image, puis chacun cite un objet à son tour. Une erreur et c\'est l\'élimination !';
  } else if (type === 'defi') {
    if (!texte(q.mot)) v.erreur(`${chemin}.mot`, 'mot ou expression à faire deviner manquant');
    Q.mot = texte(q.mot) ? q.mot.trim() : '';
    Q.reponses = [...new Set([norm(Q.mot), ...Q.reponses].filter(Boolean))];
    const interdits = liste(q.interdits);
    if (interdits.some((i) => !texte(i))) v.erreur(`${chemin}.interdits`, 'chaque mot interdit doit être un texte non vide');
    Q.interdits = interdits.filter(texte).map((i) => i.trim());
    Q.joueurs = q.joueurs ?? 1;
    if (![1, 2].includes(Q.joueurs)) v.erreur(`${chemin}.joueurs`, '1 ou 2 joueurs tirés au sort');
    Q.aide ??= Q.joueurs > 1 ? 'Faites deviner sans les mots interdits !' : 'Mime assis : mains et visage seulement, pas un mot !';
  }
  return Q;
}

function finale(v, f) {
  if (!f || typeof f !== 'object') {
    v.erreur('finale', 'objet { prenom, question, reponses } manquant');
    return null;
  }
  const F = { prenom: '', question: '', reponses: [], contient: [] };
  if (!texte(f.prenom)) v.erreur('finale.prenom', 'prénom de la personne qui ouvre la boîte manquant');
  else F.prenom = f.prenom.trim();
  if (!texte(f.question)) v.erreur('finale.question', 'question secrète manquante');
  else F.question = f.question.trim();
  if (f.aide !== undefined) F.aide = String(f.aide);
  F.reponses = liste(f.reponses).filter(texte).map(norm).filter(Boolean);
  F.contient = liste(f.contient).filter(texte).map(norm).filter(Boolean);
  if (f.empreinte !== undefined) {
    if (!/^scrypt\$[0-9a-f]{32}\$[0-9a-f]{64}$/.test(f.empreinte)) v.erreur('finale.empreinte', 'format attendu : scrypt$<sel>$<empreinte> (voir outils/empreinte.mjs)');
    else F.empreinte = f.empreinte;
  }
  if (!F.reponses.length && !F.contient.length && !F.empreinte) v.erreur('finale.reponses', 'au moins une réponse (ou une empreinte)');
  return F;
}

/** Vérifie un objet déjà lu. Renvoie { contenu, erreurs, avertissements, medias }. */
export function verifier(brut) {
  const v = new Verif();
  if (!brut || typeof brut !== 'object' || Array.isArray(brut)) {
    v.erreur('fichier', 'doit contenir un objet { titre, code, manches, rattrapage, finale }');
    return { contenu: null, erreurs: v.erreurs, avertissements: v.avertissements, medias: [] };
  }
  const durees = { ...DUREES_PAR_DEFAUT };
  if (brut.durees !== undefined) {
    for (const [t, s] of Object.entries(brut.durees ?? {})) {
      if (!TYPES.includes(t)) v.erreur(`durees.${t}`, `type inconnu (${TYPES.join(', ')})`);
      else if (!Number.isInteger(s) || s < 5 || s > 300) v.erreur(`durees.${t}`, 'nombre de secondes entre 5 et 300');
      else durees[t] = s;
    }
  }
  const manches = liste(brut.manches);
  if (!manches.length) v.erreur('manches', 'au moins une manche');
  const code = String(brut.code ?? '');
  if (!/^\d+$/.test(code)) v.erreur('code', 'chiffres de la boîte à clés manquants (ex. « 241226 »)');
  else if (manches.length && code.length !== manches.length) v.erreur('code', `${code.length} chiffres pour ${manches.length} manches : il faut un chiffre par manche`);

  const seuil = brut.seuil ?? 0.6;
  if (typeof seuil !== 'number' || seuil <= 0 || seuil > 1) v.erreur('seuil', 'part des questions à réussir par manche, entre 0 et 1 (0.6 = 3 sur 5)');

  const contenu = {
    titre: texte(brut.titre) ? brut.titre.trim() : 'Le grand quiz',
    code,
    seuil,
    manches: manches.map((m, i) => {
      const chemin = `manches[${i}]`;
      if (!m || typeof m !== 'object') {
        v.erreur(chemin, 'une manche doit être un objet { titre, questions }');
        return { titre: '', sousTitre: '', questions: [] };
      }
      if (!texte(m.titre)) v.erreur(`${chemin}.titre`, 'titre de la manche manquant');
      const qs = liste(m.questions);
      if (!qs.length) v.erreur(`${chemin}.questions`, 'au moins une question');
      return {
        titre: texte(m.titre) ? m.titre.trim() : '',
        sousTitre: texte(m.sousTitre) ? m.sousTitre.trim() : '',
        questions: qs.map((q, j) => question(v, q, `${chemin}.questions[${j}]`, durees)).filter(Boolean),
      };
    }),
    rattrapage: liste(brut.rattrapage).map((q, j) => question(v, q, `rattrapage[${j}]`, durees)).filter(Boolean),
    finale: finale(v, brut.finale),
  };
  if (!contenu.rattrapage.length) v.avert('rattrapage', 'aucune question de rattrapage : une manche ratée sera accordée d\'office');
  if (contenu.rattrapage.some((q) => ['vote', 'epreuve', 'defi', 'memoire'].includes(q.type))) v.erreur('rattrapage', 'les questions de rattrapage doivent avoir une bonne réponse (pas de vote, d\'épreuve, de défi ni de mémoire)');
  return { contenu: v.erreurs.length ? null : contenu, erreurs: v.erreurs, avertissements: v.avertissements, medias: [...v.medias] };
}

/** Lit et vérifie le fichier, puis signale les médias absents du dossier `dossierMedias`. */
export async function charger(fichier, dossierMedias) {
  let brut;
  try {
    brut = JSON.parse(await readFile(fichier, 'utf8'));
  } catch (e) {
    const msg = e.code === 'ENOENT' ? `fichier introuvable (${fichier})` : `JSON invalide : ${e.message}`;
    return { contenu: null, erreurs: [msg], avertissements: [], medias: [] };
  }
  const res = verifier(brut);
  for (const m of res.medias) {
    try {
      await access(join(dossierMedias, m));
    } catch {
      res.avertissements.push(`média absent : medias/${m}`);
    }
  }
  return res;
}

/** Empreinte de la réponse secrète, pour ne pas l'écrire en clair : scrypt$<sel>$<empreinte>. */
export function empreinte(reponse, sel) {
  return `scrypt$${sel}$${scryptSync(norm(reponse), sel, 32).toString('hex')}`;
}

export function verifierEmpreinte(attendue, reponse) {
  const [, sel] = attendue.split('$');
  const a = Buffer.from(attendue);
  const b = Buffer.from(empreinte(reponse, sel));
  return a.length === b.length && timingSafeEqual(a, b);
}
