// Écran de la télé : il affiche ce que le serveur décide, joue les sons et anime les révélations.

import { $, esc, connecter, maintenant, joue, debloquerSon, confettis, resterEveille, place } from './commun.js';

const parametres = new URLSearchParams(location.search);
if (parametres.get('jeton')) {
  localStorage.setItem('jeton-tv', parametres.get('jeton'));
  history.replaceState(null, '', location.pathname);
}
const JETON = localStorage.getItem('jeton-tv') ?? '';
const media = (f) => `/medias/${f.split('/').map(encodeURIComponent).join('/')}?jeton=${encodeURIComponent(JETON)}`;

const ecran = $('#ecran');
let v = null;
let etapeAffichee = -1;
let tirage = null;
let dernierTic = null;
let dernierIndice = 0;

const joueur = (id) => v.joueurs.find((j) => j.id === id);
const nomDe = (id) => {
  const j = joueur(id);
  return j ? `${j.av} ${esc(j.nom)}` : '?';
};
const boite = (n, anim) =>
  `<div class="boite"><span class="titre">BOÎTE À CLÉS DE ${esc((v.prenomFinale ?? 'THOMAS').toUpperCase())}</span><div class="code">${Array.from({ length: v.nbChiffres }, (_, k) => `<i class="${k < n ? 'eu' : ''}${anim && k === n - 1 ? ' neuf' : ''}">${k < n ? esc(v.chiffres[k] ?? v.code?.[k] ?? '') : '•'}</i>`).join('')}</div></div>`;
const tri = () => [...v.joueurs].sort((a, b) => b.score - a.score);

const VUES = {
  lobby() {
    const adresse = `${location.host}/jouer`;
    return `<div class="lobby"><img class="qr" src="/qr.svg" alt="QR code pour rejoindre la partie">
      <div><h1>Rejoignez la partie !</h1><p class="url">${esc(adresse)}</p><p style="font-size:2cqi;color:#e6d7c3;margin:0 0 2cqi">Scannez le QR code avec votre téléphone, écrivez votre prénom, choisissez un personnage.</p>
      <div class="joueurs" id="liste">${listeJoueurs()}</div></div></div>`;
  },
  histoire() {
    const n = v.nbChiffres;
    return `<div class="histoire"><div><h2>${esc(v.prenomFinale ?? 'Thomas')}, ton cadeau est prêt…</h2>
      <p>…mais il est enfermé dans une boîte à clés à <b>${n} chiffres</b>.</p>
      <p><b>${v.nbManches} manches</b>, un chiffre par manche. Réussissez assez de questions pour l'allumer.</p>
      <p>Une question est réussie quand <b>au moins la moitié de la table</b> trouve. Et la dernière serrure ? Ce sera <b>${esc(v.prenomFinale ?? 'Thomas')}</b>.</p></div>${boite(0)}</div>`;
  },
  manche() {
    const M = v.manche;
    return `<div class="manche"><div><p class="num">MANCHE ${v.m + 1} / ${v.nbManches}</p><h2>${esc(M.titre)}</h2><p>${esc(M.sousTitre)}</p></div>
      <div style="display:grid;justify-items:center;gap:1cqi">${boite(v.chiffres.length)}<p>En jeu : le ${v.m + 1}ᵉ chiffre · ${M.seuil} réussites sur ${M.nbQuestions}</p></div></div>`;
  },
  tirage() {
    return `<div class="defi-tv"><div><p class="surtitre">${v.question.type === 'memoire' ? 'MÉMOIRE' : 'DÉFI'} · ${esc(v.question.question.toUpperCase())}</p><h2>Tirage au sort…</h2></div>
      <div class="roue" id="roue">${v.joueurs.map((j) => `<span data-id="${esc(j.id)}">${j.av} ${esc(j.nom)}</span>`).join('')}</div><div></div></div>`;
  },
  question() {
    const Q = v.question;
    const chrono = `<div class="chrono" id="chrono" style="--p:100"><b id="sec">${v.dureeEtape ?? Q.duree}</b></div>`;
    if (Q.type === 'memoire') return memoireTV(chrono);
    if (Q.type === 'defi') {
      const noms = v.mimeurs.map(nomDe).join(' et ');
      return `<div class="defi-tv"><div><p class="surtitre">DÉFI · ${esc(Q.question.toUpperCase())}</p><h2>${noms} ${v.mimeurs.length > 1 ? 'font' : 'fait'} deviner !</h2>
        <p>${esc(Q.aide)}</p><p>Les autres : tapez vos idées sur vos téléphones, autant de fois que vous voulez.</p></div>
        <div class="q-milieu" style="width:100%">${chrono}<div class="visuel">🎭</div><div class="compte"><b id="nb">${v.nbReponses}</b><small>essais</small></div></div></div>`;
    }
    const consigne = { texte: '✍️ Écrivez votre réponse', vf: '👍 Vrai ou faux ?', vote: '🗳️ Votez pour un joueur', epreuve: '🏆 À vous de jouer, puis votez pour le champion', nom: '👆 Touchez le bon prénom' }[Q.type];
    return `<div class="q-texte">${esc(Q.question)}</div>
      <div class="q-milieu">${chrono}
        <div class="visuel${Q.indices ? ' avec-indices' : ''}">${Q.emoji ? `<div>${esc(Q.emoji)}</div>` : ''}${visuel(Q)}${Q.son ? '<p class="aide">🔊 Écoutez bien…</p>' : ''}
          ${Q.aide ? `<p class="aide">${esc(Q.aide)}</p>` : ''}${indicesTV(Q)}<p class="consigne">${consigne}</p></div>
        <div class="compte"><b id="nb">${v.nbReponses}</b><small>/ ${v.nbAttendus} réponses</small></div></div>`;
  },
  reponse() {
    const Q = v.question;
    if (Q.type === 'memoire') return memoireTV('');
    let haut = '';
    let mur = '';
    if (Q.type === 'defi') {
      haut = `<div class="bonne"><small>Le mot était</small>${esc(Q.mot)}</div>`;
      mur = v.trouve
        ? `<p class="vote-res">🎉 Trouvé par ${nomDe(v.trouve.id)} en ${Math.round(v.trouve.t)} s !</p><p class="pied" style="color:#c9b8a2">+800 pour ${nomDe(v.trouve.id)}, +500 pour ${v.mimeurs.map(nomDe).join(' et ')}</p>`
        : `<p class="vote-res" style="color:var(--rouge)">Personne n'a trouvé… le temps est écoulé !</p>`;
    } else if (Q.type === 'vote' || Q.type === 'epreuve') {
      const t = {};
      Object.values(v.reponses).forEach((g) => (t[g.txt] = (t[g.txt] || 0) + 1));
      const max = Math.max(0, ...Object.values(t));
      const gagnants = Object.keys(t).filter((n) => t[n] === max);
      const noms = gagnants.length > 3 ? `Égalité entre ${gagnants.length} joueurs` : gagnants.map(esc).join(' et ');
      const prix = Q.type === 'epreuve' && max ? `<p class="pied ok">+${Math.round(1000 / gagnants.length)} pts pour ${gagnants.length > 3 ? 'chacun' : noms} !</p>` : '';
      haut = `<div class="bonne"><small>${Q.type === 'epreuve' ? 'Le champion désigné par la table' : 'La table a parlé'}</small>${max ? `${noms} ${esc(Q.resultat)} (${max} vote${max > 1 ? 's' : ''}${gagnants.length > 3 ? ' chacun' : ''})` : 'Personne n\'a voté !'}</div>${prix}`;
      mur = `<div class="mur${v.joueurs.length > 9 ? ' dense' : ''}">${v.joueurs.filter((j) => v.reponses[j.id]).map((j, k) => `<div style="animation-delay:${k * 0.1}s"><b>${j.av} ${esc(j.nom)} vote</b>${esc(v.reponses[j.id].txt)}</div>`).join('')}</div>`;
    } else {
      haut = `<div class="bonne"><small>La bonne réponse</small>${esc(Q.affiche)}</div>${Q.explication ? `<p class="explication">${esc(Q.explication)}</p>` : ''}`;
      mur = `<div class="mur${v.joueurs.length > 9 ? ' dense' : ''}">${v.joueurs
        .map((j, k) => {
          const g = v.reponses[j.id];
          return `<div class="${g ? (g.ok ? 'j' : 'f') : ''}" style="animation-delay:${k * 0.1}s"><b>${j.av} ${esc(j.nom)}</b>${g ? `${esc(g.txt)} ${g.ok ? '✓' : '✗'}` : '<i>(rien envoyé)</i>'}</div>`;
        })
        .join('')}</div>`;
    }
    let pied = '';
    if (!v.ratt) {
      if (Q.type === 'vote' || Q.type === 'epreuve') pied = `<p class="pied ok">${Q.type === 'vote' ? 'Vote' : 'Épreuve'} : question validée pour la manche ✓</p>`;
      else if (Q.type === 'defi') pied = `<p class="pied ${v.reussi ? 'ok' : 'ko'}">${v.reussi ? 'Défi réussi : question validée ✓' : 'Défi raté : question perdue ✗'}</p>`;
      else pied = `<p class="pied ${v.reussi ? 'ok' : 'ko'}">${v.nbJustes} sur ${v.nbAttendus} ont trouvé : ${v.reussi ? 'question validée pour la manche ✓' : 'il fallait la moitié de la table ✗'}</p>`;
    } else pied = `<p class="pied ${v.reussi ? 'ok' : 'ko'}">${v.reussi ? 'Rattrapage réussi ✓' : 'Rattrapage raté ✗'}</p>`;
    return `<div class="q-texte petit">${Q.type === 'defi' ? 'Défi · ' : ''}${esc(Q.question)}</div>${haut}${mur}${pied}`;
  },
  bilan() {
    const M = v.manche;
    const nb = v.res.filter(Boolean).length;
    const pts = v.ratt ? '' : `<div class="pts">${v.res.map((r) => `<i class="${r ? 'j' : ''}">${r ? '✓' : '✗'}</i>`).join('')}</div>`;
    const msg = v.genereux
      ? 'Bon… le maître du jeu est généreux : chiffre accordé ! 🎁'
      : v.ratt
        ? v.gagne ? 'Rattrapage réussi : le chiffre s\'allume !' : 'Rattrapage raté… dernière chance !'
        : v.gagne ? `${nb} réussites sur ${M.nbQuestions} : le chiffre s'allume !` : `Seulement ${nb} sur ${M.nbQuestions}… il en fallait ${M.seuil}. Question de rattrapage !`;
    return `<div class="bilan"><div><p class="surtitre">FIN DE LA MANCHE ${v.m + 1}</p><h2>${esc(M.titre)}</h2></div>${pts}${boite(v.chiffres.length, v.nouveau)}
      <p class="msg" style="color:${v.gagne ? 'var(--vert)' : 'var(--rouge)'}">${msg}</p></div>`;
  },
  classement() {
    const t = tri().slice(0, 8);
    return `<h2 class="titre-ecran">Classement</h2><div class="classement">${t
      .map((j, k) => `<div class="ligne" style="animation-delay:${k * 0.08}s"><span>${place(k + 1)}</span><span>${j.av} ${esc(j.nom)}</span><em>${j.dernier ? `+${j.dernier}` : ''}</em><span>${j.score}</span></div>`)
      .join('')}</div>`;
  },
  podium() {
    const t = tri();
    const ordre = [t[1], t[0], t[2]];
    const hauteurs = ['17cqi', '24cqi', '12cqi'];
    return `<h2 class="titre-ecran">Le podium</h2><div class="podium">${ordre
      .map((j, k) => (j ? `<div class="marche" style="animation-delay:${[0.6, 1.2, 0][k]}s"><b>${j.av} ${esc(j.nom)}</b><span>${j.score} pts</span><div style="height:${hauteurs[k]}">${[2, 1, 3][k]}</div></div>` : '<div></div>'))
      .join('')}</div>`;
  },
  finale() {
    const prenom = esc(v.prenomFinale);
    const t = v.thomas && joueur(v.thomas);
    const titre = v.finaleOk ? `${prenom} a trouvé ! 🔓` : `Les ${v.nbChiffres} chiffres sont trouvés !`;
    const texte = v.finaleOk
      ? `<p>La dernière clé est entre ses mains… ${prenom}, appuie sur <b>Ouvrir la boîte</b> !</p>`
      : `<p>Mais la boîte a une dernière serrure, réglée sur un souvenir que <b>seul ${prenom}</b> connaît.</p><p>${t ? `${prenom}, regarde ton téléphone…` : `${prenom} doit d'abord rejoindre la partie.`}</p>`;
    return `<div class="histoire"><div><h2>${titre}</h2>${texte}</div>${boite(v.nbChiffres)}</div>`;
  },
  ouvert() {
    return `<div class="finale"><div class="carton"><div style="display:flex;justify-content:center;align-items:center;gap:3cqi">${boite(v.nbChiffres)}<span class="cle">🗝️</span></div>
      <h2>Joyeux Noël, ${esc(v.prenomFinale)} !</h2><p>Ton site est ouvert : <b style="color:var(--or);font-family:ui-monospace,Menlo,monospace">lespetitscoconsdumans.fr</b></p>
      <p style="font-size:1.8cqi;color:#c9b8a2">Le code de la boîte ? ${esc(v.code.match(/.{1,2}/g).join(' '))}.</p></div></div>`;
  },
};

/** Mémoire : affichage de l'image, puis recherche (solo) ou tours éliminatoires, puis révélation. */
function memoireTV(chrono) {
  const Q = v.question;
  const M = v.memo;
  const objets = (liste) => `<div class="puces">${liste.join('')}</div>`;
  const cites = objets(M.trouves.map((t) => `<span class="ok">${esc(t.nom)} <small>${nomDe(t.id)}</small></span>`));
  if (M.phase === 'memo') {
    const qui = M.mode === 'solo' ? `${v.mimeurs.map(nomDe).join('')}, mémorise bien !` : 'Mémorisez bien !';
    return `<div class="q-texte petit">${esc(Q.question)}</div>
      <div class="q-milieu">${chrono}<div class="visuel"><img class="memo-img" src="${media(Q.photo)}" alt="Image à mémoriser"></div><div class="compte">👀<small>${qui}</small></div></div>`;
  }
  if (M.phase === 'jeu') {
    if (M.mode === 'solo') {
      return `<div class="defi-tv"><div><p class="surtitre">MÉMOIRE</p><h2>${v.mimeurs.map(nomDe).join('')} cherche les objets…</h2><p>Objectif : ${M.objectif} sur ${M.nbObjets}. Les autres ont l'image sur leur téléphone : chut !</p></div>
        <div class="q-milieu" style="width:100%">${chrono}<div class="visuel" style="font-size:2cqi">${cites}</div><div class="compte"><b>${M.trouves.length}</b><small>/ ${M.objectif} objets</small></div></div></div>`;
    }
    const joueurs = M.ordre.map((id) => {
      const e = M.elimines.find((x) => x.id === id);
      return `<span class="${id === M.courant ? 'on' : e ? 'out' : ''}">${nomDe(id)}${e ? ` <small>${e.txt ? `« ${esc(e.txt)} »` : 'trop tard'}</small>` : ''}</span>`;
    });
    const titre = M.fini ? 'Fin de la manche mémoire !' : `Au tour de ${nomDe(M.courant)} !`;
    return `<div class="defi-tv"><div><p class="surtitre">MÉMOIRE · CHACUN SON TOUR</p><h2>${titre}</h2><p>Un objet de l'image, pas déjà cité. Une erreur et c'est l'élimination !</p></div>
      <div class="roue">${joueurs.join('')}</div>
      <div class="q-milieu" style="width:100%">${chrono}<div class="visuel" style="font-size:2cqi">${cites}</div><div class="compte"><b>${M.trouves.length}</b><small>objets cités</small></div></div></div>`;
  }
  // Révélation : l'image revient avec la liste complète
  const liste = objets(M.objets.map((o) => `<span class="${o.trouve ? 'ok' : ''}">${esc(o.nom)}</span>`).concat(M.trouves.filter((t) => !M.objets.some((o) => o.nom === t.nom)).map((t) => `<span class="ok">${esc(t.nom)}</span>`)));
  const bilan = M.mode === 'solo'
    ? `${v.mimeurs.map(nomDe).join('')} a trouvé ${M.trouves.length} objet${M.trouves.length > 1 ? 's' : ''} (objectif ${M.objectif})`
    : M.gagnants.length ? `🏆 ${M.gagnants.map(nomDe).join(' et ')} : dernier${M.gagnants.length > 1 ? 's' : ''} en lice, +500 !` : `${M.trouves.length} objets cités avant l'élimination générale`;
  return `<div class="q-texte petit">${esc(Q.question)}</div>
    <div class="memo-fin"><img class="memo-img" src="${media(Q.photo)}" alt=""><div><p class="vote-res">${bilan}</p>${liste}</div></div>
    <p class="pied ${v.reussi ? 'ok' : 'ko'}">${M.trouves.length} objet${M.trouves.length > 1 ? 's' : ''} sur ${M.objectif} demandés : ${v.reussi ? 'question validée ✓' : 'question perdue ✗'}</p>`;
}

let dernierMemo = null;
function sonsMemoire() {
  const M = v.memo;
  const avant = dernierMemo;
  dernierMemo = { phase: M.phase, trouves: M.trouves.length, elimines: M.elimines.length };
  if (!avant) return;
  if (avant.phase === 'memo' && M.phase === 'jeu') joue('gong');
  else if (M.elimines.length > avant.elimines) joue('rate');
  else if (M.trouves.length > avant.trouves) joue('pop');
}

/** Indices progressifs : tous dans la page, dévoilés un à un par le chrono (voir plus bas). */
function indicesTV(Q) {
  if (!Q.indices) return '';
  const k = nbIndicesVisibles();
  dernierIndice = k;
  return `<ol class="indices${Q.indices.length > 3 ? ' nombreux' : ''}" id="indices">${Q.indices.map((t, i) => `<li class="${i < k ? 'vu' : ''}"><b>Indice ${i + 1}</b> <span>${esc(t)}</span><i>🔒 Indice ${i + 1}</i></li>`).join('')}</ol>`;
}
function nbIndicesVisibles() {
  const Q = v.question;
  if (!Q?.indices) return 0;
  const pas = Q.duree / (Q.indices.length + 1);
  return Math.min(Q.indices.length, Math.floor(Math.max(0, (maintenant() - v.debut) / 1000) / pas));
}
function visuel(Q) {
  if (Q.video) return `<video src="${media(Q.video)}" autoplay playsinline controls></video>`;
  if (Q.photo) return `<img src="${media(Q.photo)}" alt="">`;
  return '';
}
function listeJoueurs() {
  return v.joueurs.map((j) => `<span class="${j.connecte ? '' : 'hors'}">${j.av} ${esc(j.nom)}</span>`).join('');
}

const SONS_ENTREE = { histoire: 'gong', manche: 'gong', reponse: null, podium: 'arrivee', ouvert: 'arrivee' };

function afficher() {
  const nouvelle = v.etape !== etapeAffichee;
  $('#titre').textContent = v.titre;
  $('#slots').innerHTML = v.vue === 'lobby' ? '' : Array.from({ length: v.nbChiffres }, (_, k) => `<i class="${k < v.chiffres.length ? 'eu' : ''}">${esc(v.chiffres[k] ?? '•')}</i>`).join('');
  $('#info').textContent = ['question', 'reponse', 'tirage'].includes(v.vue) ? (v.ratt ? 'Rattrapage' : `Manche ${v.m + 1}/${v.nbManches} · ${v.q + 1}/${v.manche.nbQuestions}`) : '';
  if (!nouvelle) {
    // Même écran : mise à jour discrète, sans relancer les animations ni la vidéo
    if (v.vue === 'lobby') {
      const avant = $('#liste').children.length;
      $('#liste').innerHTML = listeJoueurs();
      if (v.joueurs.length > avant) joue('pop');
      return;
    }
    if (v.vue === 'question' && !v.memo) return void ($('#nb') && ($('#nb').textContent = v.nbReponses));
    if (v.memo) sonsMemoire();
    if (v.vue === 'tirage') return;
    ecran.classList.add('calme');
    ecran.innerHTML = VUES[v.vue]();
    if (v.vue === 'finale' && v.finaleOk && !ecran.dataset.ok) {
      ecran.dataset.ok = '1';
      joue('bravo');
      confettis(80);
    }
    return;
  }
  etapeAffichee = v.etape;
  delete ecran.dataset.ok;
  ecran.classList.remove('calme');
  ecran.style.animation = 'none';
  void ecran.offsetWidth;
  ecran.style.animation = '';
  ecran.innerHTML = VUES[v.vue]?.() ?? '';
  clearTimeout(tirage);
  dernierTic = null;
  if (SONS_ENTREE[v.vue]) joue(SONS_ENTREE[v.vue]);
  if (v.vue === 'question' && v.question.son) joue(v.question.son, JETON);
  if (v.vue === 'reponse') {
    joue(v.reussi ? 'bravo' : 'rate');
    if (v.reussi) confettis(40);
  }
  if (v.vue === 'bilan') {
    joue(v.gagne ? 'cle' : 'rate');
    if (v.gagne) confettis(60);
  }
  if (v.vue === 'podium') confettis(120);
  if (v.vue === 'ouvert') setTimeout(() => confettis(260), 900);
  if (v.vue === 'tirage') tourner();
  dernierMemo = null;
  if (v.memo) sonsMemoire();
  // Photo absente du dossier medias : un cadre vide plutôt qu'une image cassée
  ecran.querySelectorAll('.visuel img').forEach((img) => img.addEventListener('error', () => img.replaceWith(Object.assign(document.createElement('div'), { textContent: '🖼️' }))));
}

/** Roue du tirage au sort : elle ralentit et s'arrête sur les joueurs choisis par le serveur. */
function tourner() {
  const spans = [...ecran.querySelectorAll('#roue span')];
  if (!spans.length) return;
  const fin = v.fin - 1500;
  let k = 0;
  const tour = () => {
    const reste = fin - maintenant();
    spans.forEach((s) => s.classList.remove('on'));
    if (reste <= 0) {
      spans.forEach((s) => s.classList.toggle('on', v.mimeurs.includes(s.dataset.id)));
      joue('gong');
      return;
    }
    spans[k++ % spans.length].classList.add('on');
    joue('tic');
    tirage = setTimeout(tour, Math.min(400, 60 + Math.max(0, 3000 - reste) / 8));
  };
  tour();
}

// Chrono de la question, à l'heure du serveur
setInterval(() => {
  if (!v || v.vue !== 'question') return;
  const D = v.dureeEtape ?? v.question.duree;
  const r = Math.max(0, (v.fin - maintenant()) / 1000);
  $('#chrono')?.style.setProperty('--p', (r / D) * 100);
  const s = Math.ceil(r);
  if ($('#sec')) $('#sec').textContent = s;
  if (s !== dernierTic && s <= 5 && s > 0) joue('tic');
  dernierTic = s;
  const k = nbIndicesVisibles();
  if (k > dernierIndice) {
    dernierIndice = k;
    document.querySelectorAll('#indices li').forEach((li, i) => li.classList.toggle('vu', i < k));
    joue('pop');
  }
}, 100);

$('#go').addEventListener('click', async () => {
  await debloquerSon();
  document.documentElement.requestFullscreen?.().catch(() => {});
  $('#demarrer').hidden = true;
  resterEveille();
});

connecter({
  bonjour: () => ({ type: 'bonjour', role: 'tv', jeton: JETON }),
  surEtat(etat) {
    v = etat;
    afficher();
  },
  surMessage(m) {
    if (m.type === 'son' && v?.question?.son) joue(v.question.son, JETON);
  },
});
