import { describe, expect, it, vi } from 'vitest'
import type { FileDownloader, HttpClient } from '@/lib/http'
import { bookingQuery, createAdminBookingService } from './bookingService'

describe('service des réservations (admin)', () => {
  it('n’envoie que les filtres renseignés', () => {
    expect(bookingQuery({ status: 'confirmed', search: '', apartment_id: 3 }, 2)).toBe('page=2&status=confirmed&apartment_id=3')
  })

  it('appelle chaque action sur la bonne réservation', async () => {
    const client: HttpClient & FileDownloader = {
      request: vi.fn(async <T,>() => ({ data: {} }) as T) as HttpClient['request'],
      download: vi.fn(async () => ({ blob: new Blob(), filename: null })),
    }
    const service = createAdminBookingService(client)

    await service.get('BT-ABCD2345')
    await service.update('BT-ABCD2345', { housekeeping_notes: 'Lit bébé' })
    await service.cancel('BT-ABCD2345', true)
    await service.approve('BT-ABCD2345')
    await service.decline('BT-ABCD2345')
    await service.refund('BT-ABCD2345', { amount: 5000, message: 'Geste', notify_guest: true, offline: false, key: 'cle' })
    await service.chargeDeposit('BT-ABCD2345', { amount: 12000, reason: 'Vitre cassée', key: 'cle' })
    await service.sendDepositLink('BT-ABCD2345', { amount: 12000, reason: 'Vitre cassée', key: 'cle' })
    await service.refundDeposit('BT-ABCD2345', { payment_id: 7, amount: 2000, offline: false, key: 'cle' })
    await service.resendConfirmation('BT-ABCD2345')
    await service.anonymize('BT-ABCD2345')

    expect(vi.mocked(client.request).mock.calls).toEqual([
      ['/admin/bookings/BT-ABCD2345'],
      ['/admin/bookings/BT-ABCD2345', { method: 'PATCH', body: { housekeeping_notes: 'Lit bébé' } }],
      ['/admin/bookings/BT-ABCD2345/cancel', { method: 'POST', body: { notify_guest: true } }],
      ['/admin/bookings/BT-ABCD2345/approve', { method: 'POST' }],
      ['/admin/bookings/BT-ABCD2345/decline', { method: 'POST' }],
      ['/admin/bookings/BT-ABCD2345/refunds', { method: 'POST', body: { amount: 5000, message: 'Geste', notify_guest: true, offline: false, key: 'cle' } }],
      ['/admin/bookings/BT-ABCD2345/deposit-charges', { method: 'POST', body: { amount: 12000, reason: 'Vitre cassée', key: 'cle' } }],
      ['/admin/bookings/BT-ABCD2345/deposit-links', { method: 'POST', body: { amount: 12000, reason: 'Vitre cassée', key: 'cle' } }],
      ['/admin/bookings/BT-ABCD2345/deposit-refunds', { method: 'POST', body: { payment_id: 7, amount: 2000, offline: false, key: 'cle' } }],
      ['/admin/bookings/BT-ABCD2345/resend-confirmation', { method: 'POST' }],
      ['/admin/bookings/BT-ABCD2345/anonymize', { method: 'POST' }],
    ])
    const photo = new File(['x'], 'vitre.jpg', { type: 'image/jpeg' })
    await service.messageGuest('BT-ABCD2345', { subject: 'Caution', text: 'Bonjour', files: [photo] })
    const [path, options] = vi.mocked(client.request).mock.lastCall ?? []
    const form = options?.body as FormData
    expect([path, options?.method]).toEqual(['/admin/bookings/BT-ABCD2345/messages', 'POST'])
    expect([form.get('subject'), form.get('text'), (form.get('files[]') as File).name]).toEqual(['Caution', 'Bonjour', 'vitre.jpg'])

    await service.downloadPdf('BT-ABCD2345')
    await service.downloadCsv({ stage: 'upcoming' })
    expect(client.download).toHaveBeenCalledWith('/admin/bookings.csv?page=1&stage=upcoming')
    expect(client.download).toHaveBeenCalledWith('/admin/bookings/BT-ABCD2345/pdf')
    await service.downloadGuestData('BT-ABCD2345')
    expect(client.download).toHaveBeenCalledWith('/admin/bookings/BT-ABCD2345/guest-data')
  })
})
