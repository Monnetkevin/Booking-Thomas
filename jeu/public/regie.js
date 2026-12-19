// Régie du maître du jeu, sur son téléphone : avancer, corriger, gérer les joueurs, recharger les
// questions. Elle voit tout, y compris les bonnes réponses : ne pas la montrer à la table !

import { $, esc, connecter, maintenant, resterEveille, place } from './commun.js';

const parametres = new URLSearchParams(location.search);
if (parametres.get('jeton')) {
  localStorage.setItem('jeton-regie', parametres.get('jeton'));
  history.replaceState(null, '', location.pathname);
}
const JETON = localStorage.getItem('jeton-regie') ?? '';
const racine = $('#regie');
let v = null;
let message = '';

const NOMS_VUES = {
  lobby: 'Salle d\'attente',
  histoire: 'Présentation',
  manche: 'Annonce de la manche',
  tirage: 'Tirage au sort',
  question: 'Question en cours',
  reponse: 'Révélation',
  bilan: 'Bilan de la manche',
  classement: 'Classement',
  podium: 'Podium',
  finale: 'Serrure de Thomas',
  ouvert: 'Boîte ouverte 🎉',
};
const nomDe = (id) => {
  const j = v.joueurs.find((x) => x.id === id);
  return j ? `${j.av} ${esc(j.nom)}` : '?';
};

function carteQuestion() {
  if (!v.question) return '';
  const Q = v.question;
  const enCours = v.vue === 'question';
  if (Q.type === 'memoire' && v.memo) return carteMemoire(Q);
  const bonne = Q.type === 'defi' ? Q.mot : Q.type === 'vote' ? '(vote : pas de bonne réponse)' : Q.type === 'epreuve' ? '(épreuve : la table désigne le champion, +1000 pts)' : Q.affiche;
  const ids = Object.keys(v.reponses ?? {});
  const corrigeable = v.vue === 'reponse' && ['texte', 'nom'].includes(Q.type);
  const lignes = v.joueurs
    .filter((j) => ids.includes(j.id))
    .map((j) => {
      const g = v.reponses[j.id];
      const detail = Q.type === 'defi' ? `${g.essais} essai${g.essais > 1 ? 's' : ''}, dernier « ${esc(g.txt)} »` : `« ${esc(g.txt)} »`;
      return corrigeable
        ? `<button class="rep${g.ok ? ' acc' : ''}" data-basculer="${esc(j.id)}"><span>${j.av} ${esc(j.nom)} : ${detail}${g.ok !== g.auto ? ' <small>(corrigé)</small>' : ''}</span><span>${g.ok ? '✓' : '✗'}</span></button>`
        : `<div class="rep${g.ok ? ' acc' : ''}" style="padding:8px 12px;border-radius:10px"><span>${j.av} ${esc(j.nom)} : ${detail}</span> <span>${['vote', 'epreuve'].includes(Q.type) ? '' : g.ok ? '✓' : '✗'}</span></div>`;
    })
    .join('');
  return `<section class="carte"><h2>${v.ratt ? 'Rattrapage' : `Manche ${v.m + 1} · question ${v.q + 1}/${v.manche.nbQuestions}`} · ${esc(Q.type)}</h2>
    <p style="margin:0;font-weight:600">${esc(Q.question)}</p>
    <dl><dt>Réponse</dt><dd>${esc(bonne ?? '')}</dd>
    ${Q.type === 'defi' ? `<dt>Fait deviner</dt><dd>${v.mimeurs.map(nomDe).join(', ')}</dd>` : ''}
    ${enCours ? `<dt>Temps</dt><dd id="reste"></dd><dt>Réponses</dt><dd>${v.nbReponses} / ${v.nbAttendus}</dd>` : ''}
    ${v.vue === 'reponse' && !['vote', 'epreuve'].includes(Q.type) ? `<dt>Résultat</dt><dd>${v.reussi ? '✓ question réussie' : '✗ question ratée'}</dd>` : ''}</dl>
    ${Q.son ? '<div class="boutons"><button data-action="son">🔊 Rejouer le son sur la télé</button></div>' : ''}
    ${corrigeable ? '<p class="petit">Toucher une réponse pour l\'accepter ou la refuser : points et réussite sont recalculés.</p>' : ''}
    ${lignes || (enCours ? '<p class="petit">Pas encore de réponse.</p>' : '')}</section>`;
}

function carteMemoire(Q) {
  const M = v.memo;
  const phase = { memo: 'Affichage de l\'image', jeu: M.mode === 'solo' ? `${v.mimeurs.map(nomDe).join('')} cherche` : M.fini ? 'Terminé' : `Au tour de ${nomDe(M.courant)}`, fin: 'Révélation' }[M.phase];
  const objets = M.objets.map((o, k) => `<li style="color:${o.trouve ? 'var(--vert)' : 'inherit'}">${o.trouve ? '✓' : '○'} ${esc(o.nom)} <small class="petit">${M.variantes[k].length > 1 ? `(${M.variantes[k].slice(1).map(esc).join(', ')})` : ''}</small></li>`).join('');
  const libres = M.trouves.filter((t) => !M.objets.some((o) => o.nom === t.nom)).map((t) => `<li style="color:var(--vert)">✓ ${esc(t.nom)} (accepté)</li>`).join('');
  const refus = M.mode === 'solo' && M.phase === 'jeu' && M.refus.length
    ? `<p class="petit" style="margin:0">Propositions refusées : touche pour accepter.</p>${M.refus.map((r) => `<button class="rep" data-accepter="${esc(r)}"><span>« ${esc(r)} »</span><span>✗</span></button>`).join('')}`
    : '';
  const repecher = M.repechable && v.vue === 'question'
    ? `<button data-action="repecher">🛟 Repêcher ${nomDe(M.repechable.id)}${M.repechable.txt ? ` (« ${esc(M.repechable.txt)} » compte)` : ''}</button>`
    : '';
  const elimines = M.elimines.length ? `<dt>Éliminés</dt><dd>${M.elimines.map((e) => `${nomDe(e.id)} ${e.txt ? `« ${esc(e.txt)} »` : '(temps)'}`).join(', ')}</dd>` : '';
  return `<section class="carte"><h2>${v.ratt ? 'Rattrapage' : `Manche ${v.m + 1} · question ${v.q + 1}/${v.manche.nbQuestions}`} · mémoire ${esc(M.mode)}</h2>
    <p style="margin:0;font-weight:600">${esc(Q.question)}</p>
    <dl><dt>Étape</dt><dd>${phase}</dd>${v.vue === 'question' ? '<dt>Temps</dt><dd id="reste"></dd>' : ''}<dt>Trouvés</dt><dd>${M.trouves.length} (objectif ${M.objectif})</dd>${elimines}
    ${v.vue === 'reponse' ? `<dt>Résultat</dt><dd>${v.reussi ? '✓ question réussie' : '✗ question ratée'}</dd>` : ''}</dl>
    <ul style="margin:0;padding-left:4px;list-style:none">${objets}${libres}</ul>${refus}${repecher ? `<div class="boutons">${repecher}</div>` : ''}</section>`;
}

function carteJoueurs() {
  const tries = [...v.joueurs].sort((a, b) => b.score - a.score);
  return `<section class="carte"><h2>Joueurs (${v.joueurs.length})</h2>
    ${tries
      .map(
        (j, k) => `<div class="ligne-j"><span>${j.connecte ? '🟢' : '⚪'} ${place(k + 1)} ${j.av} <b>${esc(j.nom)}</b> · ${j.score} pts${j.id === v.thomas ? ' · 🔑 ouvre la boîte' : ''}</span>
        ${j.id === v.thomas ? '' : `<button data-thomas="${esc(j.id)}" title="C'est lui qui répondra à la question secrète">🔑</button>`}
        <button class="danger" data-exclure="${esc(j.id)}" data-nom="${esc(j.nom)}" aria-label="Retirer ${esc(j.nom)}">✕</button></div>`,
      )
      .join('')}
    ${v.thomas ? '' : `<p class="avert" style="padding:0">Personne n'est désigné pour ouvrir la boîte : quand ${esc(v.prenomFinale)} aura rejoint, touche 🔑 à côté de son prénom.</p>`}</section>`;
}

function carteContenu() {
  const c = v.contenu;
  return `<section class="carte"><h2>Questions</h2>
    <p class="petit" style="margin:0">${esc(c.fichier)} · chargé à ${new Date(c.charge).toLocaleTimeString('fr-FR')}</p>
    <ol style="margin:0;padding-left:22px">${v.plan.map((M, i) => `<li>${esc(M.titre)} (${M.nb})${i < v.chiffres.length ? ' 🔓' : ''}${i === v.m && v.vue !== 'lobby' ? ' ◀' : ''}</li>`).join('')}</ol>
    ${c.erreurs.length ? `<p style="margin:0;color:var(--rouge);font-weight:700">Le fichier a des erreurs : les questions précédentes sont gardées.</p><ul class="erreurs">${c.erreurs.map((e) => `<li>${esc(e)}</li>`).join('')}</ul>` : ''}
    ${c.avertissements.length ? `<ul class="avert">${c.avertissements.map((e) => `<li>${esc(e)}</li>`).join('')}</ul>` : ''}
    <div class="boutons"><button data-action="recharger">🔄 Recharger les questions</button></div></section>`;
}

function afficher() {
  racine.innerHTML = `<h1>Régie · ${esc(NOMS_VUES[v.vue] ?? v.vue)}</h1>
    <button class="principal" data-action="suivant" ${v.vue === 'ouvert' ? 'disabled' : ''}>${esc(v.libelle)} →</button>
    ${message ? `<p role="status" style="margin:0;color:var(--or)">${esc(message)}</p>` : ''}
    ${v.vue === 'finale' ? `<section class="carte"><h2>Finale</h2><p style="margin:0">${v.finaleOk ? `✓ ${esc(v.prenomFinale)} a trouvé : il doit appuyer sur « Ouvrir la boîte ».` : `${esc(v.prenomFinale)} cherche la réponse sur son téléphone.`}</p><p class="petit" style="margin:0">Le bouton jaune ouvre la boîte sans attendre (si son téléphone fait des siennes).</p></section>` : ''}
    ${carteQuestion()}${carteJoueurs()}${carteContenu()}
    <section class="carte"><h2>Secours</h2><div class="boutons"><button class="danger" data-action="recommencer">Recommencer la partie (scores à zéro)</button></div>
    <p class="petit" style="margin:0">La partie est enregistrée en continu : un serveur redémarré la reprend où elle en était.</p></section>`;
  minuteur();
}

function minuteur() {
  const el = $('#reste');
  if (el && v.fin) el.textContent = `${Math.max(0, Math.ceil((v.fin - maintenant()) / 1000))} s`;
}
setInterval(minuteur, 250);

racine.addEventListener('click', (e) => {
  const b = e.target.closest('button');
  if (!b) return;
  message = '';
  if (b.dataset.action === 'recommencer') {
    if (confirm('Recommencer la partie ? Les joueurs restent inscrits, les scores et la boîte repartent de zéro.')) lien.envoyer('recommencer');
  } else if (b.dataset.action) lien.envoyer(b.dataset.action);
  else if (b.dataset.basculer) lien.envoyer('basculer', { id: b.dataset.basculer });
  else if (b.dataset.accepter) lien.envoyer('accepter', { txt: b.dataset.accepter });
  else if (b.dataset.thomas) lien.envoyer('thomas', { id: b.dataset.thomas });
  else if (b.dataset.exclure) {
    if (confirm(`Retirer ${b.dataset.nom} de la partie ?`)) lien.envoyer('exclure', { id: b.dataset.exclure });
  }
});

const lien = connecter({
  bonjour: () => ({ type: 'bonjour', role: 'regie', jeton: JETON }),
  surEtat(etat) {
    v = etat;
    afficher();
  },
  surMessage(m) {
    if (m.type !== 'retour') return;
    if (m.erreur) message = m.erreur;
    else if (m.action === 'recharger') message = m.recharge ? 'Questions rechargées ✓' : 'Fichier invalide : rien n\'a changé (voir les erreurs).';
    else return;
    if (v) afficher();
  },
});
resterEveille();
