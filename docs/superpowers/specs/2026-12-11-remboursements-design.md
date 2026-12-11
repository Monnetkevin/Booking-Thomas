# Remboursements par l'hôte (#82)

## Pourquoi

L'hôte veut pouvoir rembourser une réservation, en total ou en partie, pour n'importe quelle
raison (geste commercial, souci pendant le séjour, trop-perçu, débit sur une réservation
refusée), sans forcément l'annuler.

Décision du 2026-12-11 : le voyageur ne demande pas de remboursement. Il peut seulement annuler
son logement selon les conditions d'annulation (#203, remboursement du barème). Seul l'hôte
rembourse, manuellement.

## Périmètre

- Remboursement par l'admin depuis la fiche d'une réservation : montant (proposé : le total
  encaissé, modifiable), message au voyageur facultatif, voyageur prévenu par e-mail (case cochée
  s'il a une adresse). Rendu sur la carte (Stripe) si la réservation a été payée par carte, sinon
  noté hors ligne.
- Webhook `refund.failed` : un remboursement refusé après coup par la banque du voyageur est
  marqué échoué (l'encaissé remonte) et l'hôte reçoit une notification urgente.

Décision du 2026-12-11 : les remboursements passent uniquement par l'application, jamais par le
tableau de bord Stripe (gestion plus simple pour l'hôte ; écrit dans `deploy/README.md`).

Hors périmètre : demande de remboursement du voyageur, lien de paiement, liste globale des
mouvements Stripe, contestations.

## Règles

- Montants en centimes, relus sous le verrou du logement. Sur la carte : au plus ce qui reste de
  son débit. Hors ligne (réservation réglée hors ligne, ou choix de l'hôte quand la banque a
  refusé le remboursement sur la carte) : au plus l'encaissé net.
- Un remboursement de l'application = un remboursement Stripe (`CardRefunder`), relié par son
  identifiant (`payments.stripe_refund_id`). Clé : celle de la fenêtre de remboursement de l'hôte
  (un UUID ; rouvrir la fenêtre pour réessayer), ou `cancel-{référence}` pour une annulation.
  Elle est aussi gardée dans le remboursement Stripe (metadata `key`), Stripe oubliant ses clés
  après 24 h. Après une réponse perdue, rien n'est enregistré ; le nouvel essai avec la même clé
  reprend le remboursement déjà fait, à son montant réel (enregistré tel quel, même si le palier
  du barème a changé entre-temps), jamais un second. Refusé par la banque ou annulé, il n'a rien
  rendu : un nouveau est fait, avec la clé Stripe `{clé}-{n}`.
- Le remboursement Stripe passe en dernier dans la transaction : un refus annule tout.
- L'annulation calcule son remboursement sous le même verrou : un geste fait entre-temps est
  déduit, jamais rendu deux fois. Payée en partie hors ligne : la carte rend au plus son débit, le
  reste est noté hors ligne (l'hôte le verse) ; le voyageur ne peut alors pas annuler en ligne.
- Webhook `refund.failed` : le remboursement de cet identifiant passe en échec (historique
  « Remboursement refusé par la banque »), par une seule mise à jour conditionnelle : un
  événement renvoyé ne trouve plus rien à marquer.
- Journal `booking.refunded` : montant et carte ou non, sans le message (le journal n'est pas
  effacé à l'anonymisation).

## Limites acceptées

- Un remboursement fait malgré tout depuis le tableau de bord Stripe n'est pas vu par
  l'application. D'où la règle « toujours depuis l'application ».
- Une erreur de Stripe est gardée 24 h avec sa clé : un nouvel essai du même remboursement
  renvoie la même erreur pendant ce temps (l'hôte peut le verser hors application).
