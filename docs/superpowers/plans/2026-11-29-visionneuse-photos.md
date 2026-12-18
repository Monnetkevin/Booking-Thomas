# Visionneuse de photos de la fiche logement — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** remplacer la page « Voir les N photos » par une visionneuse (une photo en grand, carrousel), ouverte aussi au clic sur une photo de la mosaïque.

**Architecture :** `PhotoGallery` garde la mosaïque et ouvre `PhotoViewer` à un index. `PhotoViewer` est un composant d'affichage alimenté par props, dans un `<dialog>` natif ; le glissement repose sur le défilement natif (`scroll-snap`). Navigation en fonctions pures (`photoViewer.ts`), comportements dans des hooks (`useViewerKeys`, `useSnapIndex`).

**Tech Stack :** React 19, TypeScript, Tailwind 4, react-i18next, Vitest (+ Testing Library si déjà présente, sinon tests de fonctions pures seulement).

**Spec :** `docs/superpowers/specs/2026-11-29-visionneuse-photos-design.md`

## Global Constraints

- Aucune nouvelle dépendance.
- Pas de zoom.
- Arrêt à la première et à la dernière photo (pas de boucle), flèche correspondante désactivée.
- Photos rendues par `Picture` (AVIF/WebP) ; grandes tailles chargées seulement pour la photo courante et ses voisines.
- Textes en français et en anglais (`src/i18n/locales/fr.json`, `en.json`, objet `detail`).
- Animations coupées avec `prefers-reduced-motion`.
- Front vert : `cd frontend && npm run lint && npm run typecheck && npm test && npm run build`.

## Review Focus

- **Une seule photo** : visionneuse ouverte sans flèches ni vignettes, compteur « 1 / 1 ».
- **Photo sans texte alternatif** : description masquée, nom accessible « {nom} (3/12) ».
- **Glissement rapide sur téléphone** : le compteur suit la photo réellement affichée (index déduit du défilement), sans sauter ni rester en retard.
- **Ouverture sur la 8e photo** : la visionneuse s'ouvre directement dessus, sans défilement visible depuis la première.
- **Fermeture** : le focus revient sur la photo ou le bouton qui a ouvert la visionneuse ; Échap ferme la visionneuse sans autre effet.

---

### Task 1 : navigation en fonctions pures

**Files :**
- Create : `frontend/src/site/components/photoViewer.ts`
- Test : `frontend/src/site/components/photoViewer.test.ts`

**Interfaces :**
- Produces :
  - `stepIndex(index: number, delta: -1 | 1, count: number): number` — index borné à `[0, count-1]`.
  - `isLoaded(index: number, current: number): boolean` — vrai pour `current - 1 ≤ index ≤ current + 1`.
  - `indexFromScroll(scrollLeft: number, slideWidth: number, count: number): number` — `Math.round(scrollLeft / slideWidth)` borné ; 0 si `slideWidth` vaut 0.

- [ ] **Step 1 : tests**
  - `stepIndex(0, -1, 5) === 0`, `stepIndex(4, 1, 5) === 4`, `stepIndex(2, 1, 5) === 3`, `stepIndex(0, 1, 1) === 0`.
  - `isLoaded(3, 4) && isLoaded(5, 4) && !isLoaded(2, 4) && !isLoaded(6, 4)`.
  - `indexFromScroll(0, 375, 5) === 0`, `indexFromScroll(740, 375, 5) === 2` (arrondi), `indexFromScroll(9999, 375, 5) === 4`, `indexFromScroll(100, 0, 5) === 0`.
- [ ] **Step 2 :** `npx vitest run src/site/components/photoViewer.test.ts` → FAIL (module absent).
- [ ] **Step 3 :** implémenter les trois fonctions.
- [ ] **Step 4 :** même commande → PASS.

### Task 2 : hooks de comportement

**Files :**
- Create : `frontend/src/site/components/useViewerKeys.ts`, `frontend/src/site/components/useSnapIndex.ts`

**Interfaces :**
- Consumes : `indexFromScroll` (Task 1).
- Produces :
  - `useViewerKeys(open: boolean, onStep: (delta: -1 | 1) => void): void` — écoute `keydown` sur `document` tant que `open` : `ArrowLeft` → `onStep(-1)`, `ArrowRight` → `onStep(1)`. Échap reste géré par le `<dialog>`.
  - `useSnapIndex(track: RefObject<HTMLElement | null>, count: number, index: number, onIndexChange: (index: number) => void): void` —
    1. quand `index` change sans venir du défilement, `track.scrollTo({ left: index * track.clientWidth, behavior })` avec `behavior = 'instant'` à la première mise en place (ouverture directe sur la 8e photo), puis `'smooth'` (sauf `prefers-reduced-motion` → `'instant'`) ;
    2. sur `scroll` (avec `requestAnimationFrame`), calcule `indexFromScroll(...)` et appelle `onIndexChange` s'il diffère, en notant que ce changement vient du défilement (pas de `scrollTo` en retour).

- [ ] **Step 1 :** écrire les deux hooks (comportement DOM, couvert par la vérification navigateur de la Task 4 ; la logique testable est dans la Task 1).
- [ ] **Step 2 :** `npm run lint && npm run typecheck` → OK.

### Task 3 : composant `PhotoViewer`

**Files :**
- Create : `frontend/src/site/components/PhotoViewer.tsx`
- Modify : `frontend/src/i18n/locales/fr.json`, `en.json` (objet `detail`)

**Interfaces :**
- Consumes : Tasks 1 et 2, `Picture`, `ChevronLeftIcon`, `ChevronRightIcon`, `CloseIcon`.
- Produces : `PhotoViewer({ photos, name, index, onIndexChange, onClose }: { photos: PublicPhoto[]; name: string; index: number | null; onIndexChange: (index: number) => void; onClose: () => void })` — `index === null` : fermée.

Rendu :
- `<dialog>` plein écran fond sombre (`bg-night`), ouvert par `showModal()` quand `index !== null` ; `onClose` du dialog → `onClose()`.
- En-tête : nom du logement, compteur `t('detail.photoCounter', { current: index + 1, total })`, bouton ✕ `aria-label={t('common.close')}`.
- Piste horizontale `overflow-x-auto snap-x snap-mandatory` (barre masquée), une diapositive `w-full shrink-0 snap-center` par photo ; `Picture` en `object-contain`, `sizes="100vw"`, rendu seulement si `isLoaded(i, index)` (sinon diapositive vide de même taille). Chaque diapositive : `role="group"`, `aria-roledescription` = `t('detail.photoSlide')`, `aria-label` = `t('detail.photoOf', { current, total })`.
- Description sous la photo : `photo.alt` s'il existe, sinon rien ; texte alternatif de l'image = `photo.alt || \`${name} (${i + 1}/${total})\``.
- Flèches ‹ › (`hidden sm:flex`), `aria-label` `t('detail.previousPhoto')` / `t('detail.nextPhoto')`, désactivées aux extrémités ; masquées si une seule photo.
- Vignettes (`hidden sm:flex`, défilement horizontal) : bouton par photo, `Picture` taille `thumb` (`sizes="96px"`), `aria-current` sur la courante, `aria-label` `t('detail.showPhoto', { current })` ; masquées si une seule photo.
- Textes (fr / en) : `photoCounter` « {{current}} / {{total}} » ; `photoSlide` « photo » / « photo » ; `photoOf` « Photo {{current}} sur {{total}} » / « Photo {{current}} of {{total}} » ; `previousPhoto` « Photo précédente » / « Previous photo » ; `nextPhoto` « Photo suivante » / « Next photo » ; `showPhoto` « Afficher la photo {{current}} » / « Show photo {{current}} » ; `openPhoto` « Agrandir la photo {{current}} » / « Enlarge photo {{current}} ».

- [ ] **Step 1 :** écrire le composant et les textes.
- [ ] **Step 2 :** `npm run lint && npm run typecheck` → OK.

### Task 4 : branchement dans `PhotoGallery` et vérification

**Files :**
- Modify : `frontend/src/site/components/PhotoGallery.tsx`

**Interfaces :**
- Consumes : `PhotoViewer` (Task 3).

- [ ] **Step 1 :** remplacer le `<dialog>` de liste par `<PhotoViewer>` ; état `viewerIndex: number | null`. Chaque photo de la mosaïque (la grande et les 4 petites) devient un `<button>` `aria-label={t('detail.openPhoto', { current })}` qui ouvre à son index ; « Voir les N photos » ouvre à 0. Garder la référence du déclencheur et lui rendre le focus à la fermeture.
- [ ] **Step 2 :** `npm run lint && npm run typecheck && npm test && npm run build` → tout vert.
- [ ] **Step 3 : vérification navigateur** (Chromium local, page de test temporaire ou fiche `/logements/{slug}` avec photos) en 1280×800 et 375×700 : clic sur la 3e vignette de la mosaïque → visionneuse sur 3/N ; flèches et clavier ; glissement (scroll horizontal simulé) → compteur à jour ; extrémités désactivées ; Échap → fermée, focus rendu ; une seule photo → ni flèches ni vignettes. Supprimer toute page de test.
- [ ] **Step 4 : commit** (issue dédiée), PR vers `develop`.
