import type { Locale } from '@/i18n'

export type LegalPageKey = 'legal' | 'terms' | 'privacy'

interface LegalSection {
  heading: string
  paragraphs: string[]
}

interface LegalDocument {
  title: string
  description: string
  sections: LegalSection[]
}

/**
 * Trame des pages légales. Le texte définitif est fourni et validé par le propriétaire
 * (spec : rédaction non incluse) ; les passages entre crochets sont à compléter.
 */
export const legalDocuments: Record<LegalPageKey, Record<Locale, LegalDocument>> = {
  legal: {
    fr: {
      title: 'Mentions légales',
      description: 'Éditeur du site, hébergeur et contact.',
      sections: [
        { heading: 'Éditeur du site', paragraphs: ['SCI MONNET ET FILS, société civile immobilière au capital de 100 €, 12 rue de la Liberté, 37100 Tours.', 'RCS Tours 944 010 305, SIRET 944 010 305 00018. Directeur de la publication : Thomas Monnet.', 'Contact : reservation@lespetitscoconsdumans.fr, 06 72 92 52 91.'] },
        { heading: 'Hébergement', paragraphs: ['OVH SAS (OVHcloud), 2 rue Kellermann, 59100 Roubaix, France. Téléphone : 09 72 10 10 07. Serveur situé en France.'] },
        { heading: 'Location meublée de tourisme', paragraphs: ['Les numéros d’enregistrement exigés par la commune figurent sur la fiche de chaque logement concerné.'] },
        { heading: 'Propriété intellectuelle', paragraphs: ['Les textes et photos de ce site appartiennent à Thomas Monnet. Toute reproduction sans autorisation est interdite.'] },
      ],
    },
    en: {
      title: 'Legal notice',
      description: 'Site publisher, host and contact.',
      sections: [
        { heading: 'Publisher', paragraphs: ['SCI MONNET ET FILS, a French property company (société civile immobilière) with a capital of €100, 12 rue de la Liberté, 37100 Tours, France.', 'RCS Tours 944 010 305, SIRET 944 010 305 00018. Publication director: Thomas Monnet.', 'Contact: reservation@lespetitscoconsdumans.fr, +33 6 72 92 52 91.'] },
        { heading: 'Hosting', paragraphs: ['OVH SAS (OVHcloud), 2 rue Kellermann, 59100 Roubaix, France. Phone: +33 9 72 10 10 07. Server located in France.'] },
        { heading: 'Furnished tourist rental', paragraphs: ['Registration numbers required by the municipality are shown on the page of each apartment concerned.'] },
        { heading: 'Intellectual property', paragraphs: ['The texts and photos on this site belong to Thomas Monnet. Any reproduction without permission is prohibited.'] },
      ],
    },
  },
  terms: {
    fr: {
      title: 'Conditions générales de vente',
      description: 'Réservation, prix, paiement et annulation des séjours.',
      sections: [
        { heading: 'Objet', paragraphs: ['Les présentes conditions régissent la location de courte durée des logements meublés proposés sur ce site par la SCI MONNET ET FILS, ci-après « le loueur ».'] },
        { heading: 'Réservation', paragraphs: ['Votre demande est enregistrée lorsque votre carte est autorisée pour le montant total ; rien n’est alors débité. Le loueur l’accepte ou la refuse sous 24 heures au plus, et avant l’heure d’arrivée.', 'La réservation est ferme à l’acceptation du loueur : le montant est alors débité et la confirmation vous est envoyée par e-mail. En cas de refus ou sans réponse dans ce délai, l’autorisation est annulée, sans frais.'] },
        { heading: 'Prix et taxe de séjour', paragraphs: ['Le prix affiché avant le paiement comprend l’hébergement, les frais de ménage, les options choisies et la taxe de séjour due par les adultes. Il est débité en totalité lorsque le loueur accepte la réservation.'] },
        { heading: 'Paiement', paragraphs: ['Le paiement s’effectue par carte sur une page sécurisée par Stripe. Aucune donnée de carte n’est conservée par le loueur ; avec une caution, votre carte est enregistrée par Stripe (voir « Caution »).'] },
        {
          heading: 'Caution',
          paragraphs: [
            'Une caution peut être demandée. Son montant est affiché sur la fiche du logement et avant le paiement. Elle n’est ni débitée ni bloquée : avec votre accord, donné par une case à cocher distincte, votre carte est enregistrée par Stripe pour permettre un débit ultérieur dans les seuls cas prévus ci-dessous.',
            'La caution peut être débitée, en tout ou partie, pour des dégâts causés pendant votre séjour au logement, à ses équipements ou à l’immeuble, des objets ou clés manquants, ou un nettoyage exceptionnel rendu nécessaire par l’état du logement. Le montant débité correspond au préjudice réel et justifié, sans jamais dépasser celui que vous avez accepté.',
            'Aucun débit de la caution n’est possible plus de 7 jours après votre départ. Avant tout débit, le loueur vous écrit par e-mail pour vous en indiquer le motif, le montant et les justificatifs, et recueillir vos observations. Si votre banque refuse le débit, un lien de paiement du même montant peut vous être envoyé.',
            'Vous pouvez contester un débit en écrivant à reservation@lespetitscoconsdumans.fr : toute somme prélevée à tort vous est remboursée. Vous gardez dans tous les cas la possibilité de saisir le médiateur de la consommation, votre banque ou la justice.',
          ],
        },
        { heading: 'Annulation', paragraphs: ['Les conditions d’annulation propres à chaque logement sont affichées sur sa fiche et rappelées avant le paiement. Celles affichées au moment de la réservation s’appliquent.', 'Conformément à l’article L221-28 du code de la consommation, le droit de rétractation de 14 jours ne s’applique pas aux prestations d’hébergement fournies à une date déterminée.'] },
        { heading: 'Arrivée, départ et séjour', paragraphs: ['Les horaires d’arrivée et de départ figurent sur la fiche du logement, ainsi que le nombre maximal de voyageurs, qui ne peut pas être dépassé.', 'Il est interdit de fumer et d’organiser des fêtes dans les logements. Les animaux sont admis uniquement dans les logements qui proposent l’option « Animaux », à choisir lors de la réservation.'] },
        { heading: 'Réclamations et médiation', paragraphs: ['Pour toute réclamation, écrivez à reservation@lespetitscoconsdumans.fr.', 'À défaut de solution amiable, vous pouvez saisir gratuitement le médiateur de la consommation : [nom, adresse et site du médiateur].'] },
      ],
    },
    en: {
      title: 'Terms and conditions',
      description: 'Booking, price, payment and cancellation of stays.',
      sections: [
        { heading: 'Purpose', paragraphs: ['These terms govern the short-term rental of the furnished apartments offered on this site by SCI MONNET ET FILS, hereinafter “the owner”.'] },
        { heading: 'Booking', paragraphs: ['Your request is registered once your card is authorised for the full amount; nothing is charged at that point. The owner accepts or declines it within 24 hours at most, and before the check-in time.', 'The booking is final once the owner accepts it: the amount is then charged and the confirmation is sent to you by e-mail. If the request is declined or left unanswered within that time, the authorisation is cancelled at no cost.'] },
        { heading: 'Price and tourist tax', paragraphs: ['The price shown before payment includes accommodation, cleaning fee, chosen options and the tourist tax due by adults. It is charged in full when the owner accepts the booking.'] },
        { heading: 'Payment', paragraphs: ['Payment is made by card on a page secured by Stripe. No card data is kept by the owner; with a security deposit, your card is saved by Stripe (see “Security deposit”).'] },
        {
          heading: 'Security deposit',
          paragraphs: [
            'A security deposit may be required. Its amount is shown on the apartment page and before payment. It is neither charged nor held: with your consent, given by a separate checkbox, your card is saved by Stripe to allow a later charge, only in the cases set out below.',
            'The deposit may be charged, in whole or in part, for damage caused during your stay to the apartment, its equipment or the building, for missing items or keys, or for exceptional cleaning made necessary by the condition of the apartment. The amount charged matches the actual, documented loss and never exceeds the amount you accepted.',
            'The deposit cannot be charged more than 7 days after your departure. Before any charge, the owner writes to you by e-mail with the reason, the amount and the supporting documents, and to hear your comments. If your bank declines the charge, a payment link for the same amount may be sent to you.',
            'You may dispute a charge by writing to reservation@lespetitscoconsdumans.fr: any amount wrongly charged is refunded. In all cases, you remain free to refer the matter to the consumer mediator, your bank or the courts.',
          ],
        },
        { heading: 'Cancellation', paragraphs: ['The cancellation terms of each apartment are shown on its page and repeated before payment. Those shown at the time of booking apply.', 'Under article L221-28 of the French Consumer Code, the 14-day right of withdrawal does not apply to accommodation provided on a specific date.'] },
        { heading: 'Check-in, check-out and stay', paragraphs: ['Check-in and check-out times are shown on the apartment page, along with the maximum number of guests, which must not be exceeded.', 'Smoking and parties are not allowed in the apartments. Pets are only accepted in apartments offering the “Pets” option, to be selected when booking.'] },
        { heading: 'Complaints and mediation', paragraphs: ['For any complaint, write to reservation@lespetitscoconsdumans.fr.', 'If no amicable solution is found, you may refer the matter free of charge to the consumer mediator: [mediator’s name, address and website].'] },
      ],
    },
  },
  privacy: {
    fr: {
      title: 'Politique de confidentialité',
      description: 'Données collectées, finalités, durées de conservation et droits.',
      sections: [
        { heading: 'Responsable du traitement', paragraphs: ['SCI MONNET ET FILS, 12 rue de la Liberté, 37100 Tours, reservation@lespetitscoconsdumans.fr.'] },
        { heading: 'Données collectées et finalités', paragraphs: ['Pour gérer votre réservation : identité, adresse e-mail, téléphone, pays, dates de séjour et messages. Pour répondre à vos questions : les informations du formulaire de contact. Base légale : exécution du contrat ou mesures précontractuelles prises à votre demande.', 'Pour la caution, avec votre accord : votre carte, enregistrée et conservée par Stripe ; le loueur n’a jamais accès à son numéro.'] },
        { heading: 'Durée de conservation', paragraphs: ['Vos données de réservation sont anonymisées 3 ans après votre départ : seuls restent les dates, le logement, les montants et le pays, pour la comptabilité et les statistiques. Les messages du formulaire de contact sont supprimés au bout de 12 mois.', 'La carte enregistrée pour la caution est retirée de Stripe dans les jours qui suivent la fin du délai de 7 jours après votre départ, ou le refus ou l’annulation de la réservation.'] },
        { heading: 'Destinataires et sous-traitants', paragraphs: ['Stripe (paiement), OVHcloud (hébergement du site), Brevo (envoi des e-mails), Cloudflare (protection contre les robots), OpenStreetMap (affichage des cartes, qui lui transmet votre adresse IP).'] },
        { heading: 'Cookies', paragraphs: ['Ce site n’utilise pas de cookie publicitaire ni de mesure d’audience. Seuls des cookies techniques, nécessaires à la session et à la sécurité des formulaires, sont déposés.'] },
        { heading: 'Vos droits', paragraphs: ['Vous pouvez demander l’accès, la rectification, l’effacement ou la portabilité de vos données, ou vous opposer à leur traitement, en écrivant à reservation@lespetitscoconsdumans.fr. Vous pouvez aussi saisir la CNIL.'] },
      ],
    },
    en: {
      title: 'Privacy policy',
      description: 'Data collected, purposes, retention periods and rights.',
      sections: [
        { heading: 'Data controller', paragraphs: ['SCI MONNET ET FILS, 12 rue de la Liberté, 37100 Tours, France, reservation@lespetitscoconsdumans.fr.'] },
        { heading: 'Data collected and purposes', paragraphs: ['To manage your booking: identity, e-mail address, phone, country, stay dates and messages. To answer your questions: the contact form details. Legal basis: performance of the contract or pre-contractual steps taken at your request.', 'For the security deposit, with your consent: your card, saved and kept by Stripe; the owner never has access to its number.'] },
        { heading: 'Retention period', paragraphs: ['Your booking data is anonymised 3 years after your departure: only the dates, apartment, amounts and country remain, for accounting and statistics. Contact form messages are deleted after 12 months.', 'The card saved for the security deposit is removed from Stripe within days of the end of the 7-day period after your departure, or of the booking being declined or cancelled.'] },
        { heading: 'Recipients and processors', paragraphs: ['Stripe (payment), OVHcloud (site hosting), Brevo (e-mail delivery), Cloudflare (bot protection), OpenStreetMap (map display, which sends it your IP address).'] },
        { heading: 'Cookies', paragraphs: ['This site uses no advertising or audience measurement cookies. Only technical cookies, required for the session and to secure forms, are set.'] },
        { heading: 'Your rights', paragraphs: ['You may request access, rectification, erasure or portability of your data, or object to its processing, by writing to reservation@lespetitscoconsdumans.fr. You may also contact the CNIL.'] },
      ],
    },
  },
}

export const legalPaths: Record<LegalPageKey, string> = {
  legal: '/mentions-legales',
  terms: '/cgv',
  privacy: '/confidentialite',
}
