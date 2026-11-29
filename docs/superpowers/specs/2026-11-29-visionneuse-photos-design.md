# Visionneuse de photos de la fiche logement — conception

Date : 2026-11-29 · Taille : petit chantier (composant `PhotoGallery` du site public)

## Intention

Sur `/logements/{slug}`, le bouton « Voir les N photos » ouvre aujourd'hui une page plein écran
où toutes les photos sont empilées à faire défiler, et les photos de la mosaïque ne sont pas
cliquables. L'utilisateur veut une **visionneuse** : une photo en grand à la fois, que l'on fait
défiler comme un carrousel, ouverte sur la photo cliquée. Responsive.

## Objectifs

- Mosaïque conservée telle quelle (1 grande + 4 petites sur ordinateur, 1 photo sur téléphone).
- Clic sur une photo de la mosaïque (ou la photo unique sur téléphone) : visionneuse ouverte sur
  cette photo.
- « Voir les N photos » : visionneuse ouverte sur la première photo.
- Dans la visionneuse : photo en grand, compteur « 3 / 12 », description (texte alternatif de la
  photo), fermeture ✕ et Échap.
  - Ordinateur : flèches ‹ › à l'écran et flèches du clavier, rangée de vignettes cliquables.
  - Téléphone : glisser au doigt d'une photo à l'autre, photo en pleine largeur, sans vignettes.
- Grandes tailles chargées seulement à l'ouverture, au fil de la navigation (photo courante et
  voisines).
- Accessibilité : `<dialog>` natif (focus piégé), boutons nommés, photo courante annoncée, focus
  rendu à la photo cliquée à la fermeture.

## Non-objectifs

- Zoom (pincement, double-tap) : jugé inutile par l'utilisateur.
- Changement de la mosaïque ou de l'admin.

## Approches considérées

1. **Visionneuse maison** (retenue) : `<dialog>` natif comme le reste du site, glissement par le
   défilement natif (`scroll-snap`), quelques Ko, aucune dépendance, réutilise `Picture`
   (AVIF/WebP).
2. **yet-another-react-lightbox** (~6 Ko + modules, chargée au clic) : intéressante surtout pour
   le zoom ; demande un rendu sur mesure pour garder AVIF/WebP. Écartée puisque le zoom est inutile.
3. **PhotoSwipe 5** (~12 Ko) : référence du zoom mobile, mais pas pensée pour React. Écartée pour
   la même raison. Embla (carrousel seul), Swiper (lourd) et Fancybox (licence payante) écartés.

## Découpage (choix de l'implémenteur, conforme à l'architecture SOLID du projet)

- `PhotoGallery` : mosaïque, ouvre la visionneuse à un index.
- `PhotoViewer` (nouveau composant) : affichage de la visionneuse, alimenté par props
  (`photos`, `name`, `index`, `onIndexChange`, `onClose`).
- Logique de navigation (index suivant/précédent bornés, photos à précharger) en fonctions pures
  testées ; comportements (clavier, suivi du défilement) dans des hooks dédiés.
- Textes en français et en anglais (site public bilingue).

## Laissé à l'implémenteur

Animations (sobres ou absentes, respect de `prefers-reduced-motion`), style exact des flèches
et vignettes dans la charte du site, boucle ou arrêt à la dernière photo (proposition : arrêt,
flèche désactivée).
