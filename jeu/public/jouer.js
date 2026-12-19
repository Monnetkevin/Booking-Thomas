// Téléphone d'un joueur : inscription, puis une télécommande qui suit l'écran de la télé.

import { $, esc, connecter, maintenant, resterEveille, place } from './commun.js';

const corps = $('#corps');
let id = localStorage.getItem('quiz-id');
if (!id) {
  id = crypto.randomUUID?.() ?? `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
  localStorage.setItem('quiz-id', id);
}
let v = null;
let cle = '';
let avatarChoisi = localStorage.getItem('quiz-av');

const vibre = (motif) => navigator.vibrate?.(motif);
const formulaire = (idf, libelle, bouton, placeholder = 'Écris ici…') =>
  `<form id="${idf}" style="display:grid;gap:10px"><input id="${idf}-champ" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="send" maxlength="80" aria-label="${esc(libelle)}" placeholder="${esc(placeholder)}"><button class="gros">${esc(bouton)}</button></form>`;
const chrono = () => (v.fin ? '<div class="chrono-tel" aria-hidden="true"><i id="barre" style="--p:100"></i></div>' : '');

const VUES = {
  inscription() {
    const av = avatarChoisi ?? v.avatars.find((a) => !v.pris.includes(a)) ?? v.avatars[0];
    avatarChoisi = av;
    return `<h3>Bienvenue !</h3><form id="inscr" style="display:grid;gap:12px">
      <input id="prenom" maxlength="16" autocomplete="given-name" aria-label="Ton prénom" placeholder="Ton prénom" value="${esc(localStorage.getItem('quiz-nom') ?? '')}">
      <p style="font-weight:600">Choisis ton personnage</p>
      <div class="avatars">${v.avatars.map((a) => `<button type="button" data-av="${a}" aria-pressed="${a === av}" aria-label="Personnage ${a}">${a}</button>`).join('')}</div>
      <button class="gros">Rejoindre la partie</button><p class="essai" id="err"></p></form>`;
  },
  lobby: () => `<p class="grand-emoji">${v.moi.av}</p><h3>C'est bon, ${esc(v.moi.nom)} !</h3><p>Pose ton téléphone et regarde la télé : la partie commence quand le maître du jeu la lance.</p><button id="changer" style="background:none;color:var(--muted);text-decoration:underline">Changer de prénom ou de personnage</button>`,
  histoire: () => `<h3>Prêt ?</h3><p>Tu taperas tes réponses ici. Les fautes de frappe sont pardonnées !</p><p class="grand-emoji">🔐</p>`,
  manche: () => `<p style="color:var(--a);font-weight:800;letter-spacing:.1em">MANCHE ${v.m + 1}</p><h3>${esc(v.manche)}</h3><p>Les yeux sur la télé !</p>`,
  tirage: () => `<h3>Tirage au sort…</h3><p class="grand-emoji">🎲</p><p>Croise les doigts (ou pas) !</p>`,
  question() {
    const Q = v.question;
    if (Q.type === 'memoire') return memoireTel();
    if (Q.type === 'defi') {
      if (v.mimeur) {
        return `${chrono()}<p style="font-weight:800;color:var(--a)">C'est toi qui fais deviner !</p><div class="carte-mot">${esc(Q.mot)}${Q.interdits?.length ? `<small>Interdit : ${Q.interdits.map(esc).join(', ')}</small>` : ''}</div><p>${esc(Q.aide)}</p><p style="font-size:14px;color:var(--muted)">Cache bien ton écran 🤫</p>`;
      }
      return `${chrono()}<h3>Devine !</h3><p>${v.mimeurs.map(esc).join(' et ')} ${v.mimeurs.length > 1 ? 'font' : 'fait'} deviner</p>${formulaire('ft', 'Ta proposition', 'Proposer', 'Ta proposition…')}<p class="essai" id="essai" aria-live="assertive"></p>`;
    }
    if (v.reponse !== null) return `<h3>Réponse envoyée</h3><p style="font-size:22px;font-weight:700">« ${esc(v.reponse)} »</p><p>Attends la révélation sur la télé… ⏳</p>`;
    if (Q.type === 'texte') return `${chrono()}<h3>${Q.emoji ? `${esc(Q.emoji)} ` : ''}Ta réponse</h3>${formulaire('ft', 'Ta réponse', 'Envoyer')}<p class="essai" id="essai"></p>${Q.nbIndices ? `<p style="font-size:14px;color:var(--muted)">Les indices arrivent sur la télé. Une seule réponse : plus tu attends, moins tu gagnes de points !</p>` : ''}`;
    if (Q.type === 'vf') return `${chrono()}<div class="vf"><button style="background:var(--b)" data-vf="1">👍 Vrai</button><button style="background:var(--a)" data-vf="0">👎 Faux</button></div>`;
    return `${chrono()}<h3>${{ vote: 'Ton vote', epreuve: 'Qui est le champion ?' }[Q.type] ?? 'C\'est qui ?'}</h3>${Q.type === 'epreuve' ? '<p>Vote quand l\'épreuve est finie (pas pour toi !)</p>' : ''}<div class="noms">${v.choix.map((c) => `<button data-nom="${esc(c.nom)}">${c.av ?? '👤'} ${esc(c.nom)}</button>`).join('')}</div>`;
  },
  reponse() {
    const r = v.verdict;
    const Q = v.question;
    if (Q.type === 'memoire' && !r.ok) return `<div class="plein ko"><p class="verdict">Pas de points cette fois</p><p>Tu es ${place(v.moi.rang)}</p></div>`;
    if (r.ok) {
      const titre = Q.type === 'memoire' ? 'Bien mémorisé ! 🧠' : Q.type === 'epreuve' ? (r.points ? 'Champion ! 🏆' : 'A voté !') : Q.type === 'vote' ? 'A voté !' : Q.type === 'defi' ? (v.mimeur ? 'Bien joué !' : 'Trouvé !') : 'Bonne réponse !';
      return `<div class="plein ok"><p class="verdict">${titre}</p><p style="font-size:28px;font-weight:800">+${r.points}</p><p>Tu es ${place(v.moi.rang)}</p></div>`;
    }
    return `<div class="plein ko"><p class="verdict">${r.repondu || Q.type === 'defi' ? 'Raté !' : 'Trop tard !'}</p><p class="mono">${esc(r.bug)}</p><p>Tu es ${place(v.moi.rang)}</p></div>`;
  },
  bilan: () => `<h3>${v.gagne ? 'Un chiffre de plus ! 🔓' : 'Aïe… 🔒'}</h3><p>Tu es ${place(v.moi.rang)} avec ${v.moi.score} points.</p>`,
  classement: () => `<h3>Tu es ${place(v.moi.rang)}</h3><p>${v.moi.score} points. ${v.derniere ? 'Place au podium !' : 'Prochaine manche dans un instant… remplis ton verre !'}</p><p class="grand-emoji">🥂</p>`,
  podium: () => `<h3>Tu termines ${place(v.moi.rang)}</h3><p>avec ${v.moi.score} points. Bravo !</p><p>Regarde la télé : la boîte attend encore quelqu'un…</p>`,
  finale() {
    if (!v.thomas) return `<p class="grand-emoji">🔐</p><h3>Chut…</h3><p>La dernière serrure, c'est une seule personne qui peut l'ouvrir. Regarde la télé !</p>`;
    if (v.finale.ok) return `<h3>Bonne réponse !</h3><p>C'est toi qui as la dernière clé.</p><button class="ouvrir" id="ouvrir">🗝️ Ouvrir la boîte</button>`;
    return `<h3>À toi de jouer</h3><p>${esc(v.finale.question)}</p>${v.finale.aide ? `<p style="font-size:14px;color:var(--muted)">${esc(v.finale.aide)}</p>` : ''}${formulaire('ff', 'Ta réponse', 'Valider')}<p class="essai mono" id="essai" aria-live="assertive"></p>`;
  },
  ouvert() {
    if (v.thomas && v.lien) return `<h3>🎉 C'est ouvert !</h3><p>Ton cadeau t'attend.</p><a class="ouvrir" href="${esc(v.lien)}">🎁 Voir mon cadeau</a>`;
    return `<p class="grand-emoji">🎉</p><h3>C'est ouvert !</h3><p>Merci d'avoir joué. Joyeux Noël !</p>`;
  },
};

function memoireTel() {
  const M = v.memo;
  const cites = M.trouves.length ? `<ul class="cites">${M.trouves.map((t) => `<li>✓ ${esc(t.nom)}</li>`).join('')}</ul>` : '';
  const image = M.image ? `<img class="memo-tel" src="/image-joueur?id=${encodeURIComponent(id)}" alt="L'image à mémoriser">` : '';
  if (M.mode === 'solo') {
    if (v.mimeur) {
      if (M.phase === 'memo') return `${chrono()}<p class="grand-emoji">👀</p><h3>Mémorise l'image sur la télé !</h3><p>Ensuite, tape les objets dont tu te souviens : ${M.objectif} à trouver.</p>`;
      return `${chrono()}<h3>Les objets de l'image</h3><p>${M.trouves.length} / ${M.objectif} trouvés</p>${formulaire('ft', 'Un objet', 'Valider', 'Un objet…')}<p class="essai" id="essai" aria-live="assertive"></p>${cites}`;
    }
    return `${chrono()}<p style="font-weight:700">${v.mimeurs.map(esc).join('')} ${M.phase === 'memo' ? 'mémorise l\'image' : `cherche : ${M.trouves.length} / ${M.objectif}`}</p>${image}<p style="font-size:14px;color:var(--muted)">Chut, pas d'aide !</p>${cites}`;
  }
  if (M.phase === 'memo') return `${chrono()}<p class="grand-emoji">👀</p><h3>Mémorise l'image sur la télé !</h3><p>Ensuite, chacun cite un objet à son tour. Une erreur et c'est l'élimination !</p>`;
  if (M.fini) return `<h3>Fin de l'épreuve !</h3><p>Regarde la télé.</p>${cites}`;
  if (M.monTour) return `${chrono()}<h3>À toi ! 🎯</h3><p>Un objet de l'image, pas déjà cité</p>${formulaire('ft', 'Un objet', 'Valider', 'Un objet…')}${cites}`;
  if (M.moiElimine) return `<p class="grand-emoji">😵</p><h3>Éliminé !</h3><p>Regarde les autres sur la télé.</p>${cites}`;
  return `${chrono()}<h3>Au tour de ${esc(M.courantNom ?? '…')}</h3><p>Prépare ta réponse, sans souffler !</p>${cites}`;
}

function cleDe(e) {
  return [e.vue, e.etape, e.reponse ?? '', e.mimeur, e.finale?.ok, e.lien, e.thomas, e.memo?.cle].join('|');
}

function afficher() {
  $('#nom').textContent = v.moi ? `${v.moi.av} ${v.moi.nom}` : 'Quiz des Cocons';
  $('#score').textContent = v.moi ? `${v.moi.score} pts` : '';
  const k = cleDe(v);
  if (k === cle) return;
  const avant = cle.split('|')[0];
  cle = k;
  corps.innerHTML = (VUES[v.vue] ?? (() => '<p>Regarde la télé !</p>'))();
  brancher();
  if (v.vue === 'reponse' && avant !== 'reponse') vibre(v.verdict.ok ? [60, 40, 60] : 200);
  if (v.vue === 'question' && v.mimeur) vibre([100, 50, 100, 50, 300]);
}

let changement = false;
function brancher() {
  const champ = corps.querySelector('input');
  if (champ && v.vue !== 'inscription') champ.focus({ preventScroll: true });
  $('#inscr')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const nom = $('#prenom').value.trim();
    if (!nom) return void ($('#err').textContent = 'Écris ton prénom 🙂');
    localStorage.setItem('quiz-nom', nom);
    localStorage.setItem('quiz-av', avatarChoisi);
    changement = false;
    lien.envoyer('rejoindre', { id, nom, av: avatarChoisi });
    resterEveille();
  });
  corps.querySelectorAll('[data-av]').forEach((b) =>
    b.addEventListener('click', () => {
      avatarChoisi = b.dataset.av;
      corps.querySelectorAll('[data-av]').forEach((x) => x.setAttribute('aria-pressed', x === b));
    }),
  );
  $('#changer')?.addEventListener('click', () => {
    changement = true;
    cle = '';
    v = { ...v, vue: 'inscription', avatars: v.avatars, pris: [] };
    afficher();
  });
  $('#ft')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const c = $('#ft-champ');
    const val = c.value.trim();
    if (!val) return;
    if (['defi', 'memoire'].includes(v.question.type)) c.value = '';
    lien.envoyer('repondre', { valeur: val });
  });
  corps.querySelectorAll('[data-vf]').forEach((b) => b.addEventListener('click', () => lien.envoyer('repondre', { valeur: b.dataset.vf === '1' })));
  corps.querySelectorAll('[data-nom]').forEach((b) => b.addEventListener('click', () => lien.envoyer('repondre', { valeur: b.dataset.nom })));
  $('#ff')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const val = $('#ff-champ').value.trim();
    if (val) lien.envoyer('finale', { valeur: val });
  });
  $('#ouvrir')?.addEventListener('click', () => lien.envoyer('ouvrir'));
}

function retour(m) {
  const essai = $('#essai');
  if (m.action === 'rejoindre' && m.erreur) return void ($('#err') && ($('#err').textContent = m.erreur));
  if (m.action === 'repondre') {
    if (m.erreur && essai) essai.textContent = m.erreur;
    else if (m.ok === false && essai) {
      essai.textContent = m.deja ? `« ${m.txt} » : déjà trouvé !` : `« ${m.txt} » : non… essaie encore !`;
      vibre(80);
    } else if (m.ok && essai) essai.textContent = '🎉 Trouvé !';
  }
  if (m.action === 'finale' && essai) {
    if (m.attente) essai.textContent = `Doucement ! Réessaie dans ${m.attente} s.`;
    else if (m.ok === false) {
      essai.textContent = 'Erreur 404 : souvenir introuvable. Réessaie !';
      vibre(200);
    }
  }
}

setInterval(() => {
  const barre = $('#barre');
  if (!barre || !v?.fin || v.vue !== 'question') return;
  barre.style.setProperty('--p', Math.max(0, Math.min(100, ((v.fin - maintenant()) / 1000 / (v.dureeEtape ?? v.question.duree)) * 100)));
}, 250);

const lien = connecter({
  bonjour: () => ({ type: 'bonjour', role: 'joueur', id }),
  surEtat(etat) {
    if (changement && etat.vue !== 'inscription') return void (v = { ...etat, vue: 'inscription', pris: [] });
    v = etat;
    afficher();
  },
  surMessage(m) {
    if (m.type === 'retour') retour(m);
  },
});
resterEveille();
