# Écran de paiement du voyageur — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** ouvrir la réservation en ligne : page « Finaliser votre réservation » avec coordonnées, code promo, avertissement de validation par l'hôte et redirection Stripe.

**Architecture:** service API (`bookingService`, dépend de `HttpClient`) ↔ hooks React Query ↔ fonctions pures testées (formulaire → requête, classement des erreurs) ↔ composants d'affichage. Aucun calcul de prix côté front : le devis vient de `POST /api/quotes` ou `POST /api/coupons/validate`.

**Tech Stack:** React 19, React Router, TanStack Query, react-i18next, Vitest, Tailwind.

**Spec:** `docs/superpowers/specs/2026-12-09-ecran-paiement-design.md`

## Global Constraints

- Langue : français (code, commentaires, commits) ; textes d'interface en `fr.json` et `en.json`.
- Montants en centimes, affichés par `formatEuros` ; prix uniquement côté serveur.
- Services : jamais `fetch` direct, uniquement `HttpClient` (`@/lib/http`).
- Un commit par issue : tâches 1–4 → commit `Closes #79` ; tâche 5 → commit `Closes #83`.
- Vérification front : `cd frontend && npm run lint && npm run typecheck && npm test && npm run build`.

## Review Focus

- Double clic sur « Payer » : une seule réservation créée (bouton désactivé pendant l'envoi).
- URL de la page ouverte sans dates valides (lien partagé, paramètres effacés) : renvoi vers la fiche, pas de page cassée.
- Dates prises entre-temps (409) : message clair et lien vers la fiche, sans perdre la saisie.
- Stripe injoignable (503) : message « réessayez », saisie conservée.
- Code promo appliqué puis séjour invalide ou code refusé : le prix affiché retombe sur le devis normal, jamais un montant remisé obsolète.

---

### Task 1: service de réservation (création)

**Files:**
- Modify: `frontend/src/site/booking/bookingService.ts`, `frontend/src/site/booking/types.ts`
- Test: `frontend/src/site/booking/booking.test.ts`

**Interfaces:**
- Produces (types.ts) :
  - `interface BookingRequest extends StayRequest { apartment: string; name: string; email: string; phone: string; country: string; message: string | null; accept_terms: boolean; captcha_token: string | null; coupon: string | null }`
  - `interface PendingBooking { reference: string; status: BookingStatus; expires_at: string | null; total: number; currency: 'EUR'; checkout_url: string; tracking_url: string }`
- Produces (service) : `create(request: BookingRequest): Promise<PendingBooking>` → `POST /bookings`, corps = `request`, renvoie `.data`.

- [ ] **Step 1:** test `envoie la réservation en POST /bookings et renvoie la page de paiement` : faux `HttpClient` qui enregistre `(path, options)` et renvoie `{ data: { reference: 'BT-1', checkout_url: 'https://checkout.stripe.test/c/1' } }` ; attendu `path === '/bookings'`, `options.method === 'POST'`, `options.body` égal à la requête, résultat `.checkout_url` égal à l'URL.
- [ ] **Step 2:** `cd frontend && npx vitest run src/site/booking` → FAIL (`create` absent).
- [ ] **Step 3:** ajouter les types et `create` au service.
- [ ] **Step 4:** même commande → PASS.

### Task 2: fonctions pures du formulaire

**Files:**
- Create: `frontend/src/site/booking/checkoutForm.ts`
- Test: `frontend/src/site/booking/checkoutForm.test.ts`

**Interfaces:**
- Consumes : `BookingRequest` (tâche 1), `StaySelection` / `isValidStay` (`@/site/catalog/searchParams`), `ApiError`.
- Produces :
  - `interface CheckoutFormValues { name: string; email: string; phone: string; country: string; message: string; acceptTerms: boolean }`
  - `const emptyCheckoutForm: CheckoutFormValues` (country `'FR'`, acceptTerms `false`, le reste `''`)
  - `function bookingRequest(slug: string, stay: { arrival: string; departure: string; adults: number; children: number }, values: CheckoutFormValues, captchaToken: string | null, coupon: string | null): BookingRequest` — champs texte `trim()`, message vide → `null`.
  - `type CheckoutFailure = 'fields' | 'conflict' | 'unavailable' | 'other'` et `function checkoutFailure(error: unknown): CheckoutFailure | null` — `null` si pas d'erreur ; `ApiError` 422 → `'fields'`, 409 → `'conflict'`, 503 → `'unavailable'`, sinon `'other'`.
  - `function countryOptions(locale: 'fr' | 'en'): { value: string; label: string }[]` — codes ISO alpha-2 via `Intl.DisplayNames(locale, { type: 'region' })`, triés par libellé (`localeCompare`), France incluse.

- [ ] **Step 1:** tests :
  - `bookingRequest` : espaces retirés (`'  Camille Martin '` → `'Camille Martin'`), message `'  '` → `null`, `accept_terms` = `acceptTerms`, `apartment` = slug, `coupon` transmis.
  - `checkoutFailure` : `null` → `null` ; `new ApiError(422, {})` → `'fields'` ; 409 → `'conflict'` ; 503 → `'unavailable'` ; `new Error()` → `'other'`.
  - `countryOptions('fr')` contient `{ value: 'FR', label: 'France' }` et `{ value: 'GB', label: 'Royaume-Uni' }` ; liste triée.
- [ ] **Step 2:** `npx vitest run src/site/booking/checkoutForm.test.ts` → FAIL.
- [ ] **Step 3:** implémenter `checkoutForm.ts` (liste des codes ISO en constante dans le fichier).
- [ ] **Step 4:** même commande → PASS.

### Task 3: hook de création

**Files:**
- Create: `frontend/src/site/booking/useCheckout.ts`

**Interfaces:**
- Consumes : `bookingService.create` (tâche 1).
- Produces : `function useCreateBooking(service: BookingService = bookingService)` → `useMutation` dont `onSuccess` fait `window.location.assign(booking.checkout_url)`.

- [ ] **Step 1:** écrire le hook (pas de test unitaire : couvert par la vérification manuelle de la tâche 4).
- [ ] **Step 2:** `npm run typecheck` → OK.

### Task 4: page, route, bouton « Réserver », textes — commit #79

**Files:**
- Create: `frontend/src/site/pages/CheckoutPage.tsx`, `frontend/src/site/booking/CheckoutSummary.tsx`
- Modify: `frontend/src/router.tsx` (route `logements/:slug/reserver`, avant `logements/:slug`), `frontend/src/site/components/BookingPanel.tsx:145-151`, `frontend/src/i18n/locales/fr.json`, `frontend/src/i18n/locales/en.json`

**Interfaces:**
- Consumes : `useApartmentDetail(slug)` et `useQuote` (`@/site/catalog/useCatalog`), `stayFromParams`/`stayToParams` existants de `searchParams.ts` (paramètres `arrivee`, `depart`, `adultes`, `enfants`), tâches 2 et 3, `Turnstile` + `turnstileEnabled`, `TextField`, `SelectField`, `TextArea`, `Checkbox`, `QuoteBreakdown`, `Seo`.
- Produces : `CheckoutSummary({ apartment, stay, quote, children })` — carte de droite (photo, nom, dates · nuits · voyageurs, `QuoteBreakdown`) ; `children` reçoit plus tard le champ code promo (tâche 5).

- [ ] **Step 1:** `BookingPanel` : bouton « Réserver » = `Link` stylé (`buttonClasses`) vers `to('/logements/' + slug + '/reserver') + '?' + params du séjour`, affiché seulement si `quote.data` et pas d'erreur ; sinon bouton désactivé. Retirer `booking.bookSoon` (fr/en) et le paragraphe qui l'affiche.
- [ ] **Step 2:** `CheckoutPage` d'après `Checkout.dc.html` : titre « Finaliser votre réservation », lien « ← Retour au logement » ; colonne gauche : section « Vos coordonnées » (nom complet, e-mail, téléphone, pays, message facultatif), section « Paiement » (total en `formatEuros`, texte : l'hôte valide sous 24 h, carte débitée seulement à son acceptation ; redirection vers la page sécurisée Stripe) ; colonne droite : `CheckoutSummary`, case CGV (lien vers `to("/cgv")`), `Turnstile` si activé, bouton « Payer {{montant}} » `disabled` pendant `isPending`. Séjour invalide dans l'URL → `<Navigate>` vers la fiche. Erreurs : 422 sous les champs (`fieldErrors`, `captcha` en alerte générale), 409 alerte + lien fiche, 503 alerte « réessayez », autre `common.error`. Grille `lg:grid-cols-[3fr_2fr]`, une colonne sur mobile.
- [ ] **Step 3:** textes `checkout.*` dans `fr.json` et `en.json` (mêmes clés).
- [ ] **Step 4:** `cd frontend && npm run lint && npm run typecheck && npm test && npm run build` → tout OK.
- [ ] **Step 5:** vérification réelle (Playwright ou navigateur de l'utilisateur) : fiche → dates → « Réserver » → formulaire → « Payer » → redirection vers `checkout.stripe.com` (clé de test) ; double clic = une seule réservation.
- [ ] **Step 6:** commit `Paiement : écran de paiement du voyageur` + `Closes #79` (avec spec et plan).

### Task 5: code promo dans le récapitulatif — commit #83

**Files:**
- Modify: `frontend/src/site/booking/bookingService.ts`, `frontend/src/site/booking/useCheckout.ts`, `frontend/src/site/pages/CheckoutPage.tsx`, `fr.json`, `en.json`
- Create: `frontend/src/site/booking/CouponField.tsx`
- Test: `frontend/src/site/booking/booking.test.ts`

**Interfaces:**
- Produces : `validateCoupon(slug: string, stay: StayRequest, code: string): Promise<Quote>` → `POST /coupons/validate`, corps `{ apartment: slug, ...stay, code }`, renvoie `.data` ; `useCouponQuote(service?)` = `useMutation` ; `CouponField({ applied: string | null; onApply(code: string): void; onRemove(): void; pending: boolean; error: string | null })`.

- [ ] **Step 1:** test `valide un code promo en POST /coupons/validate` : path `'/coupons/validate'`, body `{ apartment: 'le-cocon', arrival, departure, adults: 2, children: 0, code: 'LOFT4' }`.
- [ ] **Step 2:** `npx vitest run src/site/booking` → FAIL ; implémenter ; → PASS.
- [ ] **Step 3:** `CouponField` (champ + « Appliquer » ; une fois appliqué : bandeau vert « CODE appliqué » + « Retirer ») ; page : devis affiché et montant du bouton = devis remisé si un code est appliqué, sinon `useQuote` ; erreur 422 → message du serveur sous le champ (`fieldErrors.code` ou `serverMessage`), aucun code retenu ; le code appliqué est passé à `bookingRequest`.
- [ ] **Step 4:** `npm run lint && npm run typecheck && npm test && npm run build` → OK ; vérification réelle avec un code de test créé dans l'admin.
- [ ] **Step 5:** commit `Paiement : code promo à l'écran de paiement` + `Closes #83`.
