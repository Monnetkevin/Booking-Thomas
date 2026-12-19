# Le grand quiz des Cocons

Quiz du réveillon façon jeu télévisé. La télé affiche les questions, chaque convive répond sur son
téléphone et le maître du jeu pilote la partie depuis le sien. Le fil rouge est la boîte à clés de
Thomas : chaque manche réussie allume un chiffre. À la fin, seul Thomas peut ouvrir la dernière
serrure, en répondant à sa question secrète. Son téléphone ouvre alors la surprise de la page
« site en construction ».

| Écran | Adresse | Qui |
|---|---|---|
| Télé | `/tv?jeton=<TV_JETON>` | ordinateur branché sur la télé |
| Joueurs | `/jouer` (QR code affiché sur la télé) | chaque convive |
| Régie | `/regie?jeton=<REGIE_JETON>` | téléphone du maître du jeu, à cacher : il montre les réponses |

Après la première ouverture, le jeton est gardé par le navigateur et retiré de la barre d'adresse.

## Déroulé

1. **Salle d'attente** : les convives scannent le QR code, puis choisissent un prénom et un personnage.
   Le joueur dont le prénom est celui de `finale.prenom` est reconnu comme Thomas. Sinon, la régie le
   désigne avec 🔑.
2. **Manches** : une manche fait gagner un chiffre si assez de questions sont réussies (`seuil` :
   0,6 donne 3 sur 5). Une question est réussie quand au moins la moitié de la table trouve. Un vote
   compte toujours comme réussi, une épreuve aussi. Un défi est réussi si quelqu'un trouve le mot.
3. **Rattrapage** : une manche ratée donne droit à une question de rattrapage. Après deux
   rattrapages ratés, le maître du jeu est « généreux » et le chiffre est accordé.
4. **Classement** après chaque manche, puis **podium**.
5. **Finale** : la question secrète n'apparaît que sur le téléphone de Thomas, avec 5 essais par
   minute au plus. Quand sa réponse est juste, il touche « Ouvrir la boîte ». La télé fête l'ouverture
   et son téléphone affiche le lien `URL_SITE/#CODE_SURPRISE`. Ce lien n'est envoyé qu'à lui.

Points : bonne réponse de 750 à 1 000 selon la rapidité, vote 200, mémoire 100 par objet, épreuve 1 000 pour le champion
désigné par la table (partagés en cas d'égalité), défi 800 pour celui qui trouve et 500 pour chaque
joueur qui fait deviner. Un vote et une épreuve comptent toujours comme réussis.

La régie a un seul gros bouton qui passe à l'écran suivant. Elle sert aussi à :

- accepter ou refuser une réponse libre après la révélation (les points sont recalculés) ;
- rejouer le son ;
- retirer un joueur ;
- recharger les questions ;
- recommencer la partie.

La partie est enregistrée en continu (`etat.json`). Un serveur redémarré reprend au même écran, avec
le même chrono. Un téléphone mis en veille retrouve sa place tout seul.

## Les questions : `questions.json`

Le fichier n'est **jamais versionné**, car le dépôt est public. Il est placé dans le dossier de
données du serveur, avec les photos, sons et vidéos dans `medias/`. On peut le modifier jusqu'à la
dernière minute, même pendant la partie : le bouton « Recharger les questions » de la régie le relit.
S'il contient une erreur, la régie l'affiche avec son emplacement (`manches[2].questions[3].reponses : …`)
et garde les questions précédentes.

Point de départ : [`contenu/questions.exemple.json`](contenu/questions.exemple.json), qui contient
les 30 questions de la maquette. Pour vérifier un fichier avant la soirée :

```bash
npm run verifier -- /srv/quiz-cocons/questions.json
```

```jsonc
{
  "titre": "Le grand quiz des Cocons",
  "code": "241226",          // un chiffre par manche
  "seuil": 0.6,              // part des questions à réussir dans une manche
  "durees": { "texte": 35, "vf": 15, "vote": 20, "epreuve": 90, "nom": 20, "defi": 60 },  // facultatif
  "manches": [
    { "titre": "Les pièges", "sousTitre": "Lisez bien les questions…", "questions": [ … ] }
  ],
  "rattrapage": [ … ],       // questions « texte », « vf » ou « nom »
  "finale": { "prenom": "Thomas", "question": "…", "aide": "…", "reponses": ["…"] }
}
```

Champs d'une question :

| Champ | Types | Rôle |
|---|---|---|
| `type` | tous | `texte` (réponse libre, par défaut), `vf` (vrai ou faux), `vote` (la table vote pour un joueur), `epreuve` (tout le monde tente une épreuve à table, puis vote pour le champion, sans pouvoir voter pour soi), `nom` (choisir le bon prénom), `defi` (mime ou faire deviner), `memoire` (une image à retenir, voir plus bas) |
| `question` | tous | texte affiché sur la télé (pour un défi : « Mime assis », « Faites deviner à deux »…) |
| `reponses` | texte, defi | réponses acceptées. Accents, majuscules, espaces et ponctuation sont ignorés, et 1 ou 2 fautes de frappe sont tolérées à partir de 5 lettres |
| `contient` | texte, defi | mots-clés : toute réponse qui en contient un est acceptée |
| `affiche` | texte | bonne réponse affichée à la révélation (sinon la première de `reponses`) |
| `explication` | tous | phrase affichée sous la bonne réponse |
| `bonne` | vf, nom | `true` / `false`, ou le prénom attendu |
| `choix` | nom | prénoms proposés (sinon ceux des joueurs) |
| `resultat` | vote, epreuve | émoji affiché avec le gagnant du vote |
| `mot`, `interdits`, `joueurs` | defi | mot à faire deviner (vu seulement par les joueurs tirés au sort), mots interdits, 1 ou 2 joueurs |
| `emoji` | tous | émojis affichés en grand (films en émojis…) |
| `son` | tous | `moteur`, `cloches`, `klaxon` ou `bouchon` (sons fabriqués par la télé), ou un fichier de `medias/` (`.mp3`, `.m4a`…) |
| `photo`, `video` | tous | fichier de `medias/` (`.jpg`, `.png`, `.webp`, `.mp4`) |
| `aide` | tous | consigne affichée sous la question |
| `indices` | texte | 1 à 5 indices dévoilés un par un sur la télé : l'image seule d'abord, puis un indice à chaque pas (durée ÷ (indices + 1)). Durée par défaut : 15 s par indice + 15 s. Une seule réponse par joueur : 1000 points avant le premier indice, 150 de moins par indice affiché |
| `duree` | tous | chrono en secondes (sinon celui du type) |

### Mémoire : une image à retenir

```jsonc
{ "type": "memoire", "mode": "solo", "question": "Le salon de Mamie", "photo": "salon.jpg",
  "affichage": 20,           // secondes d'affichage sur la télé
  "objectif": 6,             // objets à trouver pour réussir la question (par défaut : la moitié)
  "duree": 60,               // solo : temps pour citer les objets
  "tour": 20,                // élimination : temps de chaque joueur
  "objets": ["sapin", ["chat", "minou"], "bougie", "horloge"] }   // variantes entre crochets
```

- **`solo`** : un joueur est tiré au sort. L'image reste `affichage` secondes sur la télé, puis
  disparaît. Il tape les objets dont il se souvient. Les autres ont l'image sur leur téléphone pour
  suivre (lui ne l'a jamais). Chaque objet rapporte 100 points. La question est réussie à `objectif`
  objets, et la régie peut accepter une proposition refusée.
- **`elimination`** : tout le monde mémorise l'image, puis chacun cite un objet à son tour, dans un
  ordre tiré au sort. Une erreur, un objet déjà cité ou le temps dépassé éliminent le joueur. Chaque
  objet rapporte 100 points et le dernier en lice gagne 500 points. La régie peut repêcher le dernier
  éliminé.

L'article de tête est ignoré (« un sapin » = « sapin »), comme dans toutes les réponses libres.

La réponse secrète peut aussi être enregistrée sous forme d'empreinte, pour ne pas l'écrire en clair :
`node outils/empreinte.mjs "la réponse"`, puis `"empreinte": "scrypt$…"` à la place de `reponses`.
Les fautes de frappe ne sont alors plus tolérées.

## En local

```bash
cd jeu
npm install
npm run dev        # questions d'exemple si donnees/questions.json n'existe pas
npm test
```

Sans `REGIE_JETON` ni `TV_JETON`, des jetons provisoires sont affichés au démarrage. Pour jouer avec
de vrais téléphones sur le même Wi-Fi : `http://<adresse-de-l-ordinateur>:3000/jouer`.

## Sur le VPS

Le jeu tourne dans sa propre stack Docker (`deploy/jeu`) derrière le Caddy du serveur, à l'adresse
`jeu.lespetitscoconsdumans.fr`.

1. **DNS** : un enregistrement `A` pour `jeu.lespetitscoconsdumans.fr` vers le VPS, sans `AAAA`.
2. **Données** :
   ```bash
   sudo mkdir -p /srv/quiz-cocons/medias
   sudo chown -R 1000:1000 /srv/quiz-cocons    # utilisateur « node » du conteneur
   ```
   puis déposer `questions.json` et les médias (par exemple
   `scp -r medias questions.json vps:/srv/quiz-cocons/`).
3. **Secrets** :
   ```bash
   cd ~/booking-staging/deploy/jeu
   cp .env.example .env && chmod 600 .env
   nano .env      # REGIE_JETON et TV_JETON : openssl rand -hex 16 ; CODE_SURPRISE : code de la carte
   docker compose up -d --build
   ```
4. **Caddy** : le bloc `jeu.lespetitscoconsdumans.fr` est dans `deploy/caddy-prod/conf/Caddyfile`.
   Après la mise à jour de la recette :
   `cd ~/booking-staging/deploy/caddy-prod && docker compose exec caddy caddy reload --config /etc/caddy/Caddyfile`.
   Le certificat est obtenu au premier accès.

Remplacer les questions : modifier `/srv/quiz-cocons/questions.json`, puis « Recharger les questions »
dans la régie. Aucun redémarrage n'est nécessaire. Nouvelle partie de zéro : bouton « Recommencer »,
ou `docker compose down`, suppression de `/srv/quiz-cocons/etat.json`, puis `docker compose up -d`.

## Le soir même

- [ ] `npm run verifier` sur le vrai `questions.json` : aucune erreur, aucun média absent.
- [ ] `CODE_SURPRISE` rempli, et le lien testé une fois.
- [ ] Partie d'essai la veille avec deux téléphones, puis « Recommencer ».
- [ ] Télé : ordinateur branché, volume monté, `/tv` ouvert, bouton « Allumer l'écran » touché
      (active le son et le plein écran).
- [ ] Wi-Fi de la maison accessible aux invités, ou 4G.
- [ ] Régie ouverte sur ton téléphone, luminosité au minimum : elle montre les réponses !
- [ ] Après la soirée : `docker compose down` et effacer `/srv/quiz-cocons` si les photos ne doivent
      pas rester sur le serveur.
