import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { initials } from '@/admin/components/initials'
import { PageHeader } from '@/admin/components/PageHeader'
import { ErrorState } from '@/components/feedback/ErrorState'
import { ArrowLeftIcon, ClockIcon, CopyIcon, DownloadIcon, MailIcon } from '@/components/icons'
import { Alert } from '@/components/ui/Alert'
import { Badge } from '@/components/ui/Badge'
import { Button } from '@/components/ui/Button'
import { Section } from '@/components/ui/Section'
import { Spinner } from '@/components/ui/Spinner'
import { ApiError } from '@/lib/api'
import { formatDateTime, formatLongDate } from '@/lib/dates'
import { formatEuros } from '@/lib/money'
import { ApprovalSection } from '../components/ApprovalSection'
import { BookingHistoryList } from '../components/BookingHistoryList'
import { BookingStatusBadge } from '../components/BookingStatusBadge'
import { effectiveCheckOutTime } from '../checkOutTime'
import { CancelBookingDialog } from '../components/CancelBookingDialog'
import { DepositSection } from '../components/DepositSection'
import { GuestPrivacySection } from '../components/GuestPrivacySection'
import { GuestForm } from '../components/GuestForm'
import { GuestMessageDialog } from '../components/GuestMessageDialog'
import { LateCheckoutDialog } from '../components/LateCheckoutDialog'
import { RefundDialog } from '../components/RefundDialog'
import type { MessageDraft } from '../guestMessage'
import { useBooking, useDownloadBookingPdf, useResendConfirmation, useUpdateBooking } from '../useAdminBookings'

/**
 * Fiche d'une réservation : séjour (départ tardif), voyageur (écrire, copier l'e-mail, corriger),
 * historique, paiement, caution et actions (validation d'une réservation payée, confirmation, PDF,
 * impression, annulation).
 */
function BookingDetailContent({ reference }: { reference: string }) {
  const { t } = useTranslation()
  const booking = useBooking(reference)
  const resend = useResendConfirmation(reference)
  const pdf = useDownloadBookingPdf(reference)
  const update = useUpdateBooking(reference)
  const [cancelling, setCancelling] = useState(false)
  const [refunding, setRefunding] = useState(false)
  const [editing, setEditing] = useState(false)
  const [lateCheckout, setLateCheckout] = useState(false)
  // Message au voyageur ouvert : vide, ou avec le texte préparé pour la caution.
  const [writing, setWriting] = useState<{ draft?: MessageDraft } | null>(null)
  const [messageSent, setMessageSent] = useState(false)
  const [copied, setCopied] = useState(false)

  if (booking.isPending) return <Spinner label={t('common.loading')} />
  if (booking.isError) {
    if (booking.error instanceof ApiError && booking.error.status === 404) return <Alert tone="info">{t('admin.bookings.notFound')}</Alert>
    return <ErrorState onRetry={() => void booking.refetch()} />
  }

  const data = booking.data
  const confirmed = data.status === 'confirmed' || data.status === 'completed'
  const refundable = data.refundable
  const copyEmail = () => {
    if (!data.guest_email) return
    void navigator.clipboard?.writeText(data.guest_email).then(() => setCopied(true))
  }

  const write = (draft?: MessageDraft) => {
    setMessageSent(false)
    setWriting({ draft })
  }
  // Texte préparé dans la langue du voyageur.
  const warnAboutDeposit = () => {
    const texts = `admin.bookings.message.deposit.${data.locale === 'en' ? 'en' : 'fr'}` as const
    write({ subject: t(`${texts}.subject`), text: t(`${texts}.text`, { name: data.guest_name }) })
  }

  return (
    <>
      <Link to="/admin/reservations" className="mb-3 inline-flex min-h-11 items-center gap-2 text-sm font-semibold no-underline print:hidden">
        <ArrowLeftIcon width={18} height={18} />
        {t('admin.bookings.title')}
      </Link>
      <PageHeader
        title={t('admin.bookings.detailTitle', { reference: data.reference })}
        subtitle={data.created_at ? t('admin.bookings.createdOn', { date: formatDateTime(data.created_at) }) : undefined}
        actions={
          <Button variant="secondary" onClick={() => window.print()} className="print:hidden">
            {t('admin.bookings.print')}
          </Button>
        }
      />
      {data.status === 'awaiting_approval' && <ApprovalSection booking={data} />}
      {resend.isSuccess && (
        <div className="mb-4">
          <Alert tone="success">{t('admin.bookings.resent', { email: data.guest_email ?? '' })}</Alert>
        </div>
      )}
      {messageSent && (
        <div className="mb-4">
          <Alert tone="success">{t('admin.bookings.message.sent', { email: data.guest_email ?? '' })}</Alert>
        </div>
      )}
      {[pdf, resend].map((mutation, index) =>
        mutation.isError ? (
          <div key={index} className="mb-4">
            <Alert tone="danger">{(mutation.error instanceof ApiError && mutation.error.serverMessage) || t('common.error')}</Alert>
          </div>
        ) : null,
      )}

      <div className="grid gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] [&>*]:min-w-0">
        <div className="space-y-5">
          <Section
            title={t('admin.bookings.stay')}
            actions={
              <div className="flex flex-wrap items-center gap-2.5">
                {data.status === 'confirmed' && (
                  <Button variant="secondary" size="sm" onClick={() => setLateCheckout(true)} className="print:hidden">
                    <ClockIcon width={18} height={18} />
                    {t('admin.bookings.lateCheckout.button')}
                  </Button>
                )}
                <BookingStatusBadge status={data.status} />
              </div>
            }
          >
            <dl className="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-2.5 text-[15px]">
              <dt className="text-muted">{t('admin.bookings.columns.apartment')}</dt>
              <dd className="font-semibold">{data.apartment.name}</dd>
              <dt className="text-muted">{t('admin.bookings.arrival')}</dt>
              <dd className="font-semibold first-letter:uppercase">{formatLongDate(data.arrival)}</dd>
              <dt className="text-muted">{t('admin.bookings.departure')}</dt>
              <dd className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span className="font-semibold first-letter:uppercase">
                  {formatLongDate(data.departure)} · {effectiveCheckOutTime(data)}
                </span>
                {data.check_out_time && <Badge tone="accent">{t('admin.bookings.lateCheckout.agreed')}</Badge>}
              </dd>
              <dt className="text-muted">{t('admin.bookings.duration')}</dt>
              <dd className="font-semibold">{t('admin.bookings.nightsCount', { count: data.nights })}</dd>
              <dt className="text-muted">{t('admin.bookings.guests')}</dt>
              <dd className="font-semibold">{t('admin.bookings.adultsChildren', { adults: data.adults, children: data.children })}</dd>
              <dt className="text-muted">{t('admin.bookings.source')}</dt>
              <dd className="font-semibold">{t(`admin.bookings.sources.${data.source}`)}</dd>
            </dl>
            {data.guest_message && (
              <blockquote className="mt-4 rounded-xl bg-sand px-4 py-3 text-[15px] whitespace-pre-line">{data.guest_message}</blockquote>
            )}
          </Section>

          <Section
            title={t('admin.bookings.guest')}
            actions={
              <Button variant="ghost" aria-expanded={editing} onClick={() => setEditing((value) => !value)} className="print:hidden">
                {editing ? t('admin.common.cancel') : t('admin.bookings.editGuest')}
              </Button>
            }
          >
            <div className="flex flex-wrap items-center gap-3">
              <span aria-hidden="true" className="flex size-11 shrink-0 items-center justify-center rounded-full bg-accent-soft font-bold text-accent-strong">
                {initials(data.guest_name)}
              </span>
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{data.guest_name}</p>
                <p className="text-sm break-all text-muted">{[data.guest_email, data.guest_phone].filter(Boolean).join(' · ') || t('admin.bookings.noContact')}</p>
              </div>
              {data.guest_email && (
                <div className="flex flex-wrap gap-2 print:hidden">
                  <Button variant="secondary" onClick={() => write()}>
                    <MailIcon width={18} height={18} />
                    {t('admin.bookings.write')}
                  </Button>
                  <Button variant="secondary" onClick={copyEmail}>
                    <CopyIcon width={18} height={18} />
                    {copied ? t('admin.bookings.copied') : t('admin.bookings.copyEmail')}
                  </Button>
                </div>
              )}
            </div>
            {data.housekeeping_notes && !editing && (
              <p className="mt-3 text-sm text-muted">
                {t('admin.bookings.housekeepingNotes')} : {data.housekeeping_notes}
              </p>
            )}
            {editing && (
              <div className="mt-5 border-t border-line pt-5">
                <GuestForm key={`${data.guest_email}-${data.guest_phone}-${data.housekeeping_notes}`} booking={data} update={update} />
              </div>
            )}
          </Section>

          <Section title={t('admin.bookings.history')}>
            <BookingHistoryList events={data.history} />
          </Section>
        </div>

        <div className="space-y-5">
          <Section title={t('admin.bookings.payment')}>
            <ul className="space-y-1.5 text-[15px]">
              {data.price_lines.map((line, index) => (
                <li key={index} className="flex justify-between gap-3">
                  <span>{line.label}</span>
                  <span className="tabular-nums">{formatEuros(line.amount)}</span>
                </li>
              ))}
              <li className="flex justify-between gap-3 border-t border-border pt-2 text-lg font-bold">
                <span>{t('admin.bookings.total')}</span>
                <span className="tabular-nums">{formatEuros(data.total_amount)}</span>
              </li>
            </ul>
            <h3 className="mt-5 mb-2 font-sans text-sm font-bold tracking-normal">{t('admin.bookings.payments')}</h3>
            {data.payments.length === 0 ? (
              <p className="text-sm text-muted">{t('admin.bookings.noPayment')}</p>
            ) : (
              <ul className="space-y-1 text-sm">
                {data.payments.map((payment) => (
                  <li key={payment.id} className="flex justify-between gap-3">
                    <span>
                      {t(`admin.bookings.paymentTypes.${payment.type}`)} · {t(`admin.bookings.paymentStatuses.${payment.status}`)}
                      {payment.created_at && ` · ${formatDateTime(payment.created_at)}`}
                    </span>
                    <span className="tabular-nums">{formatEuros(payment.amount)}</span>
                  </li>
                ))}
              </ul>
            )}
            <p className="mt-4 text-sm text-muted">
              {t('admin.bookings.policy', { policy: t(`admin.apartments.policies.${data.cancellation_policy.policy}`, { defaultValue: data.cancellation_policy.policy }) })}{' '}
              {data.cancellation_policy.tiers.map((tier) => t('admin.bookings.tier', { days: tier.days_before, percent: tier.refund_percent })).join(' · ')}
            </p>
          </Section>

          {data.deposit && <DepositSection booking={data} deposit={data.deposit} onWarnGuest={warnAboutDeposit} />}

          {(confirmed || data.refund_proposal || refundable) && (
            <Section title={t('admin.bookings.actions')} className="print:hidden">
              <div className="flex flex-col gap-2.5 [&>*]:w-full [&>*]:justify-center">
                {confirmed && data.guest_email && (
                  <Button variant="secondary" loading={resend.isPending} onClick={() => resend.mutate()}>
                    {t('admin.bookings.resend')}
                  </Button>
                )}
                {confirmed && (
                  <Button variant="secondary" loading={pdf.isPending} onClick={() => pdf.mutate()}>
                    <DownloadIcon />
                    {t('admin.bookings.pdf')}
                  </Button>
                )}
                {refundable && (
                  <Button variant="secondary" onClick={() => setRefunding(true)}>
                    {t('admin.bookings.refund.button')}
                  </Button>
                )}
                {data.refund_proposal && (
                  <Button variant="danger" onClick={() => setCancelling(true)}>
                    {t('admin.bookings.cancel')}
                  </Button>
                )}
              </div>
            </Section>
          )}
          <GuestPrivacySection booking={data} />
        </div>
      </div>

      {data.refund_proposal && <CancelBookingDialog booking={data} open={cancelling} onClose={() => setCancelling(false)} />}
      {refunding && refundable && <RefundDialog booking={data} refundable={refundable} onClose={() => setRefunding(false)} />}
      {writing && (
        <GuestMessageDialog
          reference={data.reference}
          guestName={data.guest_name}
          draft={writing.draft}
          onSent={() => {
            setWriting(null)
            setMessageSent(true)
          }}
          onClose={() => setWriting(null)}
        />
      )}
      {lateCheckout && <LateCheckoutDialog booking={data} onClose={() => setLateCheckout(false)} />}
    </>
  )
}

/** Une fiche par réservation : passer à une autre (notification) repart de zéro, sans ses messages ni ses fenêtres. */
export function BookingDetailPage() {
  const { reference = '' } = useParams()
  return <BookingDetailContent key={reference} reference={reference} />
}
