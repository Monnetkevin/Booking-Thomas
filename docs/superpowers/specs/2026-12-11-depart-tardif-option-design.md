# Option « Départ tardif » qui fixe l'heure de départ (#213)

## Intention

Un départ tardif vendu comme option (écran « Personnalisez votre séjour », #58) doit fixer
l'heure de départ de la réservation (#212), sans que l'admin la saisisse à la main. Le planning
ménage, le récapitulatif de la veille, les e-mails et la page de suivi lisent déjà cette heure.

## Approches

- **Retenue : une heure de départ facultative sur l'option.** Remplie, l'option est un départ
  tardif ; tout le reste (prix, code promo, délai de commande, page Stripe) reste celui des
  options.
- Écartée : une option « Départ tardif » à part, réglée dans chaque logement. Elle referait ce
  que les options savent déjà faire.

## Règles

- Champ « Heure de départ (départ tardif) » sur la fiche option (`extras.check_out_time`,
  facultatif). Une telle option se compte par séjour (quantité 1).
- À l'enregistrement de l'option : l'heure doit tomber, pour chaque logement coché, après son
  heure de départ et avant son heure d'arrivée (`Apartment::allowsLateCheckout`, même règle que
  le départ tardif saisi par l'admin) : le ménage passe avant le voyageur suivant.
- À la création de la réservation (voyageur au paiement, ou admin en manuel) : heure de départ
  = celle de l'option choisie ; plusieurs, la plus tardive. Copiée dans la réservation :
  modifier l'option ensuite ne change pas les réservations faites. L'admin peut la corriger
  dans le détail une fois la réservation validée (bouton « Départ tardif » de #212).

## Hors périmètre

- Ajouter une option à une réservation existante (n'existe pas ; le bouton « Départ tardif »
  de #212 sert à ça).
- Proposer le départ tardif seulement quand aucun voyageur n'arrive le même jour : la règle
  « avant l'heure d'arrivée » laisse passer le ménage, et l'hôte valide chaque réservation.
- Heures d'un logement changées après coup : les options déjà enregistrées ne sont pas
  revérifiées.
