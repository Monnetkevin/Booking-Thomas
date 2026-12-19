import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { saveFile } from '@/lib/saveFile'
import { adminBookingService, type AdminBookingService } from './bookingService'
import type { BookingFilters, DepositChargeInput, DepositRefundInput, GuestInput, GuestMessageInput, ManualBookingInput, RefundInput } from './types'

export const bookingKeys = {
  all: ['admin', 'bookings'] as const,
  list: (filters: BookingFilters, page: number) => ['admin', 'bookings', 'list', filters, page] as const,
  detail: (reference: string) => ['admin', 'bookings', 'detail', reference] as const,
}

export function useBookingList(filters: BookingFilters, page: number, service: AdminBookingService = adminBookingService) {
  return useQuery({ queryKey: bookingKeys.list(filters, page), queryFn: () => service.list(filters, page), placeholderData: keepPreviousData })
}

export function useBooking(reference: string, service: AdminBookingService = adminBookingService) {
  return useQuery({ queryKey: bookingKeys.detail(reference), queryFn: () => service.get(reference) })
}

/** Une réservation modifiée change aussi le planning, le tableau de bord et les statistiques. */
function useRefreshAdmin() {
  const queryClient = useQueryClient()
  return () => queryClient.invalidateQueries({ queryKey: ['admin'] })
}

export function useUpdateBooking(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: (input: GuestInput) => service.update(reference, input), onSuccess: refresh })
}

export function useCancelBooking(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: (notifyGuest: boolean) => service.cancel(reference, notifyGuest), onSuccess: refresh })
}

export function useApproveBooking(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: () => service.approve(reference), onSettled: refresh })
}

export function useDeclineBooking(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: () => service.decline(reference), onSettled: refresh })
}

/** Remboursement par l'hôte, total ou partiel. */
export function useRefundBooking(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  // Aussi après un refus (encaissé changé) : la fiche montre l'état réel.
  return useMutation({ mutationFn: (input: RefundInput) => service.refund(reference, input), onSettled: refresh })
}

/** Débit de la caution ; la fiche est relue même après un refus. */
export function useChargeDeposit(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: (input: DepositChargeInput) => service.chargeDeposit(reference, input), onSettled: refresh })
}

export function useSendDepositLink(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: (input: DepositChargeInput) => service.sendDepositLink(reference, input), onSettled: refresh })
}

export function useRefundDeposit(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: (input: DepositRefundInput) => service.refundDeposit(reference, input), onSettled: refresh })
}

/** Message au voyageur ; la fiche est relue pour son historique. */
export function useMessageGuest(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: (input: GuestMessageInput) => service.messageGuest(reference, input), onSuccess: refresh })
}

export function useResendConfirmation(reference: string, service: AdminBookingService = adminBookingService) {
  return useMutation({ mutationFn: () => service.resendConfirmation(reference) })
}

export function useDownloadBookingPdf(reference: string, service: AdminBookingService = adminBookingService) {
  return useMutation({ mutationFn: async () => saveFile(await service.downloadPdf(reference), `${reference}.pdf`) })
}

export function useDownloadGuestData(reference: string, service: AdminBookingService = adminBookingService) {
  return useMutation({ mutationFn: async () => saveFile(await service.downloadGuestData(reference), `donnees-voyageur-${reference}.json`) })
}

export function useAnonymizeGuest(reference: string, service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: () => service.anonymize(reference), onSuccess: refresh })
}

export function useDownloadBookingsCsv(service: AdminBookingService = adminBookingService) {
  return useMutation({ mutationFn: async (filters: BookingFilters) => saveFile(await service.downloadCsv(filters), 'reservations.csv') })
}

export function useCreateBooking(service: AdminBookingService = adminBookingService) {
  const refresh = useRefreshAdmin()
  return useMutation({ mutationFn: (input: ManualBookingInput) => service.create(input), onSuccess: refresh })
}
