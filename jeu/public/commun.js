// Outils partagés par la télé, les téléphones et la régie : connexion temps réel, horloge du
// serveur, sons synthétisés, confettis.

export const $ = (s, r = document) => r.querySelector(s);
export const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

// ---------- Horloge : les chronos suivent l'heure du serveur, pas celle de chaque téléphone ----------

let decalage = 0;
export const maintenant = () => Date.now() + decalage;

// ---------- Connexion ----------

/**
 * Connexion WebSocket qui se rétablit toute seule (téléphone en veille, Wi-Fi capricieux…).
 * @param {object} o
 * @param {() => object} o.bonjour message envoyé à chaque (re)connexion
 * @param {(etat: object) => void} o.surEtat
 * @param {(msg: object) => void} [o.surMessage] autres messages (retours d'action, sons…)
 */
export function connecter({ bonjour, surEtat, surMessage = () => {} }) {
  let ws;
  let attente = 500;
  let bandeau;
  const montrer = (texte) => {
    if (!texte) return bandeau?.remove(), (bandeau = null);
    bandeau ??= document.body.appendChild(Object.assign(document.createElement('div'), { className: 'bandeau', role: 'status' }));
    bandeau.textContent = texte;
  };
  const ouvrir = () => {
    ws = new WebSocket(`${location.protocol === 'https:' ? 'wss' : 'ws'}://${location.host}/ws`);
    ws.onopen = () => {
      attente = 500;
      montrer('');
      ws.send(JSON.stringify(bonjour()));
    };
    ws.onmessage = (e) => {
      const m = JSON.parse(e.data);
      if (m.maintenant) decalage = m.maintenant - Date.now();
      if (m.type === 'etat') surEtat(m.etat);
      else if (m.type === 'refus') {
        montrer(m.message);
        ws.onclose = null;
        ws.close();
      } else surMessage(m);
    };
    ws.onclose = () => {
      montrer('Connexion perdue… on réessaie');
      setTimeout(ouvrir, attente);
      attente = Math.min(attente * 2, 5000);
    };
  };
  ouvrir();
  // Retour de veille : on vérifie tout de suite au lieu d'attendre le prochain essai
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && ws.readyState > 1) ouvrir();
  });
  return {
    envoyer(type, donnees = {}) {
      if (ws.readyState !== 1) return false;
      ws.send(JSON.stringify({ type, ...donnees }));
      return true;
    },
  };
}

/** Garde l'écran allumé (téléphones posés sur la table, télé). */
export async function resterEveille() {
  try {
    let verrou = await navigator.wakeLock?.request('screen');
    document.addEventListener('visibilitychange', async () => {
      if (document.visibilityState === 'visible' && (!verrou || verrou.released)) verrou = await navigator.wakeLock?.request('screen').catch(() => null);
    });
  } catch {
    // Non disponible (ancien navigateur, page non sécurisée) : tant pis
  }
}

// ---------- Sons ----------

let ac;
const audio = () => (ac ??= new (window.AudioContext || window.webkitAudioContext)());
export const debloquerSon = () => audio().resume();
function bruit(d) {
  const a = audio();
  const b = a.createBuffer(1, a.sampleRate * d, a.sampleRate);
  const c = b.getChannelData(0);
  for (let i = 0; i < c.length; i++) c[i] = Math.random() * 2 - 1;
  const s = a.createBufferSource();
  s.buffer = b;
  return s;
}
function env(g, t, v, at, r) {
  g.gain.setValueAtTime(0, t);
  g.gain.linearRampToValueAtTime(v, t + at);
  g.gain.exponentialRampToValueAtTime(0.0001, t + at + r);
}
function note(fq, debut, volume, duree, type = 'triangle') {
  const a = audio();
  const t = a.currentTime + debut;
  const o = a.createOscillator();
  const g = a.createGain();
  o.type = type;
  o.frequency.value = fq;
  env(g, t, volume, 0.01, duree);
  o.connect(g).connect(a.destination);
  o.start(t);
  o.stop(t + duree + 0.1);
}
const SONS = {
  moteur() {
    const a = audio(), t = a.currentTime, o = a.createOscillator(), f = a.createBiquadFilter(), g = a.createGain();
    o.type = 'sawtooth';
    o.frequency.setValueAtTime(45, t);
    o.frequency.exponentialRampToValueAtTime(190, t + 1.6);
    o.frequency.exponentialRampToValueAtTime(120, t + 1.9);
    o.frequency.exponentialRampToValueAtTime(260, t + 3);
    f.type = 'lowpass';
    f.frequency.value = 900;
    env(g, t, 0.35, 0.1, 3);
    o.connect(f).connect(g).connect(a.destination);
    o.start(t);
    o.stop(t + 3.2);
  },
  cloches() {
    for (let i = 0; i < 10; i++) note([2637, 3136, 2794][i % 3], i * 0.13 + Math.random() * 0.04, 0.12, 0.35, 'sine');
  },
  klaxon() {
    const a = audio(), t = a.currentTime;
    [0, 0.45].forEach((d) => [392, 494].forEach((fq) => {
      const o = a.createOscillator(), g = a.createGain(), f = a.createBiquadFilter();
      o.type = 'square';
      o.frequency.value = fq;
      f.type = 'lowpass';
      f.frequency.value = 1600;
      g.gain.setValueAtTime(0.12, t + d);
      g.gain.setValueAtTime(0, t + d + 0.32);
      o.connect(f).connect(g).connect(a.destination);
      o.start(t + d);
      o.stop(t + d + 0.35);
    }));
  },
  bouchon() {
    const a = audio(), t = a.currentTime, o = a.createOscillator(), g = a.createGain();
    o.frequency.setValueAtTime(900, t);
    o.frequency.exponentialRampToValueAtTime(140, t + 0.07);
    env(g, t, 0.6, 0.002, 0.1);
    o.connect(g).connect(a.destination);
    o.start(t);
    o.stop(t + 0.15);
    const n = bruit(1.4), f = a.createBiquadFilter(), g2 = a.createGain();
    f.type = 'highpass';
    f.frequency.value = 4000;
    env(g2, t + 0.15, 0.08, 0.2, 1.1);
    n.connect(f).connect(g2).connect(a.destination);
    n.start(t + 0.12);
  },
  bravo() {
    [523, 659, 784, 1047].forEach((fq, i) => note(fq, i * 0.09, 0.18, 0.35));
  },
  rate() {
    const a = audio(), t = a.currentTime, o = a.createOscillator(), g = a.createGain();
    o.type = 'square';
    o.frequency.setValueAtTime(220, t);
    o.frequency.linearRampToValueAtTime(150, t + 0.3);
    env(g, t, 0.08, 0.01, 0.3);
    o.connect(g).connect(a.destination);
    o.start(t);
    o.stop(t + 0.35);
  },
  arrivee() {
    [392, 523, 659, 784, 659, 784, 1047].forEach((fq, i) => note(fq, i < 6 ? i * 0.16 : 1.05, 0.2, i < 6 ? 0.3 : 1.2));
    const a = audio(), t = a.currentTime, n = bruit(3), f = a.createBiquadFilter(), g = a.createGain();
    f.type = 'bandpass';
    f.frequency.value = 2500;
    env(g, t + 1, 0.12, 0.3, 2.2);
    n.connect(f).connect(g).connect(a.destination);
    n.start(t + 1);
  },
  tic() {
    note(1200, 0, 0.05, 0.05, 'sine');
  },
  gong() {
    [196, 247, 294].forEach((fq) => note(fq, 0, 0.15, 1.2));
  },
  cle() {
    [1568, 2093, 2637].forEach((fq, i) => note(fq, 0.25 + i * 0.07, 0.15, 0.6, 'sine'));
  },
  pop() {
    note(660, 0, 0.12, 0.12, 'sine');
    note(990, 0.06, 0.1, 0.15, 'sine');
  },
};
export const SONS_CONNUS = Object.keys(SONS);
let enCours;
/** Joue un son synthétisé, ou un fichier du dossier medias (avec le jeton de la télé). */
export function joue(nom, jeton) {
  try {
    if (SONS[nom]) return SONS[nom]();
    enCours?.pause();
    enCours = new Audio(`/medias/${nom.split('/').map(encodeURIComponent).join('/')}?jeton=${encodeURIComponent(jeton ?? '')}`);
    enCours.play().catch(() => {});
  } catch {
    // Pas de son : le jeu continue
  }
}

// ---------- Confettis ----------

export function confettis(n) {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const c = document.createElement('canvas');
  c.className = 'confettis';
  document.body.append(c);
  const x = c.getContext('2d');
  const r = devicePixelRatio || 1;
  const l = (c.width = innerWidth * r);
  const h = (c.height = innerHeight * r);
  c.style.width = innerWidth + 'px';
  c.style.height = innerHeight + 'px';
  const cols = ['#c05630', '#2f6b3a', '#d39a12', '#2d4a7a', '#ffd76a', '#f8f2ea'];
  const m = Array.from({ length: n }, () => ({ x: Math.random() * l, y: -Math.random() * h, v: (2 + Math.random() * 4) * r, d: (Math.random() - 0.5) * 2 * r, a: Math.random() * 6, s: (Math.random() - 0.5) * 0.3, t: (6 + Math.random() * 7) * r, c: cols[Math.floor(Math.random() * 6)] }));
  const t0 = performance.now();
  (function f(t) {
    x.clearRect(0, 0, l, h);
    for (const p of m) {
      p.y += p.v;
      p.x += p.d;
      p.a += p.s;
      x.save();
      x.translate(p.x, p.y);
      x.rotate(p.a);
      x.fillStyle = p.c;
      x.fillRect(-p.t / 2, -p.t / 4, p.t, p.t / 2);
      x.restore();
    }
    if (t - t0 < 7000) requestAnimationFrame(f);
    else c.remove();
  })(t0);
}

/** « 1ᵉʳ », « 2ᵉ »… */
export const place = (n) => (n === 1 ? '1ᵉʳ' : `${n}ᵉ`);
