// Serveur du quiz : pages (télé, joueur, régie), médias, QR code et WebSocket.
// Variables d'environnement : voir jeu/README.md.

import { createServer } from 'node:http';
import { readFile, writeFile, rename, mkdir, stat } from 'node:fs/promises';
import { createReadStream, existsSync } from 'node:fs';
import { join, extname, resolve, dirname, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { randomBytes, timingSafeEqual } from 'node:crypto';
import { WebSocketServer } from 'ws';
import QRCode from 'qrcode';
import { charger } from './contenu.js';
import { Partie } from './partie.js';

const ICI = dirname(fileURLToPath(import.meta.url));
const PUBLIC = resolve(ICI, '../public');
const PORT = Number(process.env.PORT ?? 3000);
const DONNEES = resolve(process.env.DONNEES ?? join(ICI, '../donnees'));
const MEDIAS = join(DONNEES, 'medias');
const ETAT = join(DONNEES, 'etat.json');
const EXEMPLE = resolve(ICI, '../contenu/questions.exemple.json');
const QUESTIONS = resolve(process.env.QUESTIONS ?? join(DONNEES, 'questions.json'));
const URL_JEU = (process.env.URL_JEU ?? '').replace(/\/$/, '');
const URL_SITE = (process.env.URL_SITE ?? 'https://lespetitscoconsdumans.fr').replace(/\/$/, '');
const CODE_SURPRISE = (process.env.CODE_SURPRISE ?? '').replace(/[^A-Za-z0-9]/g, '').toUpperCase();
const LIEN_FINAL = CODE_SURPRISE ? `${URL_SITE}/#${CODE_SURPRISE}` : URL_SITE;

function jeton(nom) {
  const v = process.env[nom] ?? '';
  if (v.length >= 16) return v;
  if (process.env.NODE_ENV === 'production') {
    console.error(`${nom} manquant ou trop court (16 caractères au moins).`);
    process.exit(1);
  }
  const g = randomBytes(12).toString('base64url');
  console.warn(`${nom} absent : jeton provisoire « ${g} » (à définir dans .env pour la soirée).`);
  return g;
}
const JETON_REGIE = jeton('REGIE_JETON');
const JETON_TV = jeton('TV_JETON');
const egal = (a, b) => typeof a === 'string' && a.length === b.length && timingSafeEqual(Buffer.from(a), Buffer.from(b));
const roleDuJeton = (j) => (egal(j, JETON_REGIE) ? 'regie' : egal(j, JETON_TV) ? 'tv' : null);

// ---------- Contenu ----------

let etatContenu = { fichier: '', erreurs: [], avertissements: [], charge: 0 };

async function lireContenu() {
  const fichier = existsSync(QUESTIONS) ? QUESTIONS : EXEMPLE;
  const r = await charger(fichier, MEDIAS);
  etatContenu = { fichier: fichier === EXEMPLE ? 'questions.exemple.json (exemple)' : fichier, erreurs: r.erreurs, avertissements: r.avertissements, charge: Date.now() };
  return r.contenu;
}

await mkdir(MEDIAS, { recursive: true });
const premier = await lireContenu();
if (!premier) {
  console.error('Fichier de questions invalide :\n- ' + etatContenu.erreurs.join('\n- '));
  process.exit(1);
}
if (etatContenu.fichier.includes('exemple')) console.warn(`Pas de ${QUESTIONS} : questions d'exemple chargées.`);

// ---------- Partie ----------

const connexions = new Map(); // id joueur → nombre de téléphones connectés
let aDiffuser = false;
let aSauver = null;

const partie = new Partie({
  contenu: premier,
  estConnecte: (id) => (connexions.get(id) ?? 0) > 0,
  surChangement: () => {
    if (!aDiffuser) {
      aDiffuser = true;
      queueMicrotask(diffuser);
    }
    clearTimeout(aSauver);
    aSauver = setTimeout(sauver, 300);
  },
  lienFinal: LIEN_FINAL,
});

try {
  partie.restaurer(JSON.parse(await readFile(ETAT, 'utf8')));
  console.log(`Partie reprise : écran « ${partie.E.vue} », ${partie.E.joueurs.length} joueurs.`);
} catch (e) {
  if (e.code !== 'ENOENT') console.warn(`État illisible, nouvelle partie : ${e.message}`);
}

async function sauver() {
  try {
    await writeFile(`${ETAT}.tmp`, JSON.stringify(partie.exporter()));
    await rename(`${ETAT}.tmp`, ETAT);
  } catch (e) {
    console.error(`Sauvegarde impossible : ${e.message}`);
  }
}

// ---------- HTTP ----------

const TYPES = {
  '.html': 'text/html; charset=utf-8',
  '.css': 'text/css; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.json': 'application/json',
  '.svg': 'image/svg+xml',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.webp': 'image/webp',
  '.gif': 'image/gif',
  '.mp3': 'audio/mpeg',
  '.m4a': 'audio/mp4',
  '.ogg': 'audio/ogg',
  '.wav': 'audio/wav',
  '.mp4': 'video/mp4',
  '.webm': 'video/webm',
  '.ico': 'image/x-icon',
};
const PAGES = { '/jouer': 'jouer.html', '/tv': 'tv.html', '/regie': 'regie.html' };

function entetes(res, type, cache = 'no-cache') {
  res.setHeader('Content-Type', type);
  res.setHeader('Cache-Control', cache);
  res.setHeader('X-Content-Type-Options', 'nosniff');
  res.setHeader('Referrer-Policy', 'no-referrer');
  res.setHeader('X-Frame-Options', 'DENY');
  res.setHeader(
    'Content-Security-Policy',
    "default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self' ws: wss:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
  );
}

/** Envoie un fichier de `racine`, avec prise en charge des plages (lecture vidéo sur iPhone). */
async function fichier(req, res, racine, chemin, cache) {
  const complet = resolve(racine, '.' + chemin);
  if (!complet.startsWith(racine + sep)) return erreur(res, 404);
  let infos;
  try {
    infos = await stat(complet);
    if (!infos.isFile()) throw new Error();
  } catch {
    return erreur(res, 404);
  }
  entetes(res, TYPES[extname(complet).toLowerCase()] ?? 'application/octet-stream', cache);
  res.setHeader('Accept-Ranges', 'bytes');
  const plage = /^bytes=(\d*)-(\d*)$/.exec(req.headers.range ?? '');
  if (plage && (plage[1] || plage[2])) {
    let debut = plage[1] ? Number(plage[1]) : infos.size - Number(plage[2]);
    let fin = plage[1] && plage[2] ? Number(plage[2]) : infos.size - 1;
    debut = Math.max(0, debut);
    fin = Math.min(fin, infos.size - 1);
    if (debut > fin) {
      res.writeHead(416, { 'Content-Range': `bytes */${infos.size}` });
      return res.end();
    }
    res.writeHead(206, { 'Content-Range': `bytes ${debut}-${fin}/${infos.size}`, 'Content-Length': fin - debut + 1 });
    return createReadStream(complet, { start: debut, end: fin }).pipe(res);
  }
  res.writeHead(200, { 'Content-Length': infos.size });
  if (req.method === 'HEAD') return res.end();
  createReadStream(complet).pipe(res);
}

function erreur(res, code) {
  entetes(res, 'text/plain; charset=utf-8');
  res.writeHead(code);
  res.end(code === 404 ? 'Introuvable' : code === 403 ? 'Accès refusé' : 'Erreur');
}

const urlJeu = (req) => URL_JEU || `${req.headers['x-forwarded-proto'] ?? 'http'}://${req.headers.host}`;

const serveur = createServer(async (req, res) => {
  try {
    const url = new URL(req.url, 'http://x');
    const p = decodeURIComponent(url.pathname);
    if (!['GET', 'HEAD'].includes(req.method)) return erreur(res, 405);
    if (p === '/') {
      res.writeHead(302, { Location: '/jouer' });
      return res.end();
    }
    if (p === '/sante') {
      entetes(res, 'text/plain; charset=utf-8');
      return res.end('ok');
    }
    if (PAGES[p]) return fichier(req, res, PUBLIC, '/' + PAGES[p]);
    if (p.startsWith('/static/')) return fichier(req, res, PUBLIC, p.slice('/static'.length), 'public, max-age=300');
    if (p.startsWith('/medias/')) {
      // Photos de famille : seulement pour la télé et la régie
      if (!roleDuJeton(url.searchParams.get('jeton') ?? '')) return erreur(res, 403);
      return fichier(req, res, MEDIAS, p.slice('/medias'.length), 'private, max-age=3600');
    }
    if (p === '/image-joueur') {
      // Mémoire en solo : les autres joueurs suivent avec l'image, jamais le joueur tiré au sort
      const photo = partie.imageJoueur(url.searchParams.get('id') ?? '');
      if (!photo) return erreur(res, 403);
      return fichier(req, res, MEDIAS, '/' + photo, 'no-store');
    }
    if (p === '/qr.svg') {
      const svg = await QRCode.toString(`${urlJeu(req)}/jouer`, { type: 'svg', margin: 1, errorCorrectionLevel: 'M', color: { dark: '#17120e', light: '#ffffff' } });
      entetes(res, 'image/svg+xml');
      return res.end(svg);
    }
    return erreur(res, 404);
  } catch (e) {
    console.error(e);
    if (!res.headersSent) erreur(res, 500);
  }
});

// ---------- WebSocket ----------

const wss = new WebSocketServer({
  server: serveur,
  path: '/ws',
  maxPayload: 4096,
  verifyClient: ({ origin, req }) => {
    // Pas de connexion depuis une autre page web que celles du jeu
    if (!origin) return true;
    try {
      return new URL(origin).host === req.headers.host;
    } catch {
      return false;
    }
  },
});

const envoyer = (ws, msg) => ws.readyState === 1 && ws.send(JSON.stringify(msg));

function vuePour(ws) {
  if (ws.role === 'tv') return partie.vueTV();
  if (ws.role === 'regie') return { ...partie.vueRegie(), contenu: etatContenu, connectes: [...connexions].filter(([, n]) => n > 0).map(([id]) => id) };
  return partie.vueJoueur(ws.id);
}

function diffuser() {
  aDiffuser = false;
  const maintenant = Date.now();
  for (const ws of wss.clients) {
    if (!ws.role) continue;
    // Une vue en erreur ne doit jamais arrêter la partie des autres écrans
    try {
      envoyer(ws, { type: 'etat', maintenant, etat: vuePour(ws) });
    } catch (e) {
      console.error(`Vue ${ws.role} impossible :`, e);
    }
  }
}

function brancher(ws, id) {
  if (ws.id === id) return;
  debrancher(ws);
  ws.id = id;
  connexions.set(id, (connexions.get(id) ?? 0) + 1);
}
function debrancher(ws) {
  if (!ws.id) return;
  const n = (connexions.get(ws.id) ?? 1) - 1;
  if (n > 0) connexions.set(ws.id, n);
  else connexions.delete(ws.id);
  ws.id = null;
}

const ACTIONS = {
  joueur: {
    rejoindre(ws, m) {
      const r = partie.rejoindre(m.id, m.nom, m.av);
      if (!r.erreur) brancher(ws, r.id);
      return r.erreur ? r : {};
    },
    repondre: (ws, m) => partie.repondre(ws.id, m.valeur),
    finale: (ws, m) => partie.repondreFinale(ws.id, m.valeur),
    ouvrir: (ws) => partie.ouvrir(ws.id),
  },
  regie: {
    suivant: () => partie.suivant(),
    basculer: (ws, m) => partie.basculer(m.id),
    exclure: (ws, m) => partie.exclure(m.id),
    thomas: (ws, m) => partie.designerThomas(m.id),
    repecher: () => partie.repecher(),
    accepter: (ws, m) => partie.accepterObjet(m.txt),
    recommencer: () => partie.recommencer(),
    son: () => {
      for (const c of wss.clients) if (c.role === 'tv') envoyer(c, { type: 'son' });
    },
    async recharger() {
      const c = await lireContenu();
      if (c) partie.remplacerContenu(c);
      else partie.changer();
      return { recharge: Boolean(c), erreurs: etatContenu.erreurs };
    },
  },
};

wss.on('connection', (ws) => {
  ws.vivant = true;
  ws.jetons = 30;
  ws.on('pong', () => (ws.vivant = true));
  ws.on('close', () => {
    const avait = ws.id;
    debrancher(ws);
    if (avait) partie.changer();
  });
  ws.on('message', async (brut) => {
    if (--ws.jetons < 0) return; // plus de 30 messages en 3 secondes : ignorés
    let m;
    try {
      m = JSON.parse(brut);
    } catch {
      return;
    }
    if (!m || typeof m.type !== 'string') return;
    if (m.type === 'bonjour') {
      if (m.role === 'joueur') {
        ws.role = 'joueur';
        if (typeof m.id === 'string' && partie.joueur(m.id)) {
          brancher(ws, m.id);
          partie.changer();
        } else ws.id = null;
      } else {
        const role = roleDuJeton(m.jeton);
        if (role !== m.role) return envoyer(ws, { type: 'refus', message: 'Lien incomplet : jeton absent ou faux.' });
        ws.role = role;
      }
      return envoyer(ws, { type: 'etat', maintenant: Date.now(), etat: vuePour(ws) });
    }
    const action = ACTIONS[ws.role]?.[m.type];
    if (!action) return;
    if (ws.role === 'joueur' && m.type !== 'rejoindre' && !ws.id) return envoyer(ws, { type: 'retour', action: m.type, erreur: 'Inscris-toi d\'abord' });
    try {
      const r = (await action(ws, m)) ?? {};
      envoyer(ws, { type: 'retour', action: m.type, ...r });
    } catch (e) {
      console.error(e);
      envoyer(ws, { type: 'retour', action: m.type, erreur: 'Erreur du serveur' });
    }
    if (ws.role === 'joueur') envoyer(ws, { type: 'etat', maintenant: Date.now(), etat: vuePour(ws) });
  });
});

setInterval(() => {
  for (const ws of wss.clients) {
    ws.jetons = 30;
    if (!ws.vivant) ws.terminate();
    else {
      ws.vivant = false;
      ws.ping();
    }
  }
}, 3000 * 10).unref();
setInterval(() => {
  for (const ws of wss.clients) ws.jetons = 30;
}, 3000).unref();

serveur.listen(PORT, () => {
  console.log(`Quiz prêt sur le port ${PORT} : /tv?jeton=…  /regie?jeton=…  /jouer`);
});

const arreter = async () => {
  clearTimeout(aSauver);
  await sauver();
  process.exit(0);
};
process.on('SIGTERM', arreter);
process.on('SIGINT', arreter);
