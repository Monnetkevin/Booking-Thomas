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

- Montants en centimes. Remboursement ≤ encaissé net (paiements réussis − remboursements),
  relu sous le verrou du logement. Payée par carte : au plus ce qui reste du débit de la carte
  (une part réglée hors ligne en plus se rend hors de l'application).
- Stripe : `PaymentGateway::refund(pi, total)` vise un total remboursé sur le paiement. Chaque
  remboursement enregistré sur la carte porte l'identifiant du paiement ; le total demandé à
  Stripe est la somme de ces remboursements (`CardRefunder`). L'annulation suit la même règle :
  un geste déjà fait n'est plus retranché du remboursement du barème.
- Le remboursement Stripe passe en dernier dans la transaction : un refus annule tout.
- L'annulation calcule son remboursement sous le même verrou : un geste fait entre-temps est
  déduit, jamais rendu deux fois.
- Webhook `refund.failed` : sous le même verrou, le dernier remboursement réussi de ce montant sur
  ce paiement passe en échec ; un événement renvoyé ne trouve plus rien à marquer.
- Journal `booking.refunded` : montant et carte ou non, sans le message (le journal n'est pas
  effacé à l'anonymisation).

## Limites acceptées

- Un remboursement fait malgré tout depuis le tableau de bord Stripe n'est pas vu : le suivant
  fait dans l'application serait compté dessus. D'où la règle « toujours depuis l'application ».
