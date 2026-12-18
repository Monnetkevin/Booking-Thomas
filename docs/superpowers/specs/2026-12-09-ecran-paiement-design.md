# Écran de paiement du voyageur (#79, #83) — design court

Validé par l'utilisateur le 2026-12-09 (option B : #79 + #83 ensemble, options #58 plus tard).

## Intention
Ouvrir la réservation en ligne : depuis la fiche, le voyageur saisit ses coordonnées, voit le prix
calculé par le serveur (code promo compris), est prévenu de la validation par l'hôte sous 24 h, puis
paie sur Stripe Checkout.

## Objectifs / hors périmètre
- Objectifs : bouton « Réserver » actif, page « Finaliser votre réservation » (maquette
  `Checkout.dc.html`), code promo dans le récapitulatif, redirection Stripe.
- Hors périmètre : étape Options (#58, viendra s'intercaler avant cette page), page de retour
  (#78 ; la page de suivi `/reservation/:reference` sert déjà de retour Stripe).
- Anti-objectif : aucun prix calculé côté front.

## Approches
- **Page dédiée** (retenue) : adresse propre, l'étape Options s'y insère plus tard, fidèle à la maquette.
- Modale sur la fiche : écartée (pas d'adresse, pas de place pour une étape intermédiaire).

## Design
- Route `logements/:slug/reserver?arrivee&depart&adultes&enfants` (et `/en/...`). « Réserver » de
  `BookingPanel` actif quand le devis est valide ; remplace le texte « ouvre très bientôt ».
- Champs selon `StoreBookingRequest` : nom complet, e-mail, téléphone, pays (liste ISO, FR par
  défaut), message facultatif, acceptation des CGV, captcha Turnstile (composant de Contact).
- Encart Paiement : montant total ; validation par l'hôte sous 24 h, carte débitée seulement à
  l'acceptation ; redirection vers Stripe.
- Code promo : « Appliquer » → `POST /api/coupons/validate` (renvoie le devis remisé) ; « Retirer »
  revient au devis normal ; le code accepté part avec la réservation.
- « Payer X € » → `POST /api/bookings` → `window.location.assign(checkout_url)`. 422 sous les
  champs ; 409 alerte + lien vers la fiche.
- Architecture SOLID : `bookingService.create()` / `validateCoupon()` (dépend de `HttpClient`),
  hooks React Query, fonctions pures testées (formulaire → requête, erreurs), composants
  d'affichage ; textes fr/en.

## Laissé au constructeur
Découpage exact des composants, liste des pays (Intl.DisplayNames), libellés.
