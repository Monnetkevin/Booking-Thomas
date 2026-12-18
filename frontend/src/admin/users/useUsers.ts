import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { Role } from '@/admin/auth/types'
import type { InviteInput } from './types'
import type { UserService } from './userService'

export const userKeys = { all: (service: UserService) => ['admin', 'users', service.scope] as const }

export function useAccounts(service: UserService) {
  return useQuery({ queryKey: userKeys.all(service), queryFn: () => service.list() })
}

function useRefresh(service: UserService) {
  const queryClient = useQueryClient()
  return () => queryClient.invalidateQueries({ queryKey: userKeys.all(service) })
}

export function useInviteAccount(service: UserService) {
  const refresh = useRefresh(service)
  return useMutation({ mutationFn: (input: InviteInput) => service.invite(input), onSuccess: refresh })
}

export function useSetAccountActive(service: UserService) {
  const refresh = useRefresh(service)
  return useMutation({
    mutationFn: ({ id, active }: { id: number; active: boolean }) => service.setActive(id, active),
    onSuccess: refresh,
  })
}

export function useSetAccountRole(service: UserService) {
  const refresh = useRefresh(service)
  return useMutation({
    mutationFn: ({ id, role }: { id: number; role: Role }) => service.setRole(id, role),
    onSuccess: refresh,
  })
}

export function useSendPasswordReset(service: UserService) {
  return useMutation({ mutationFn: (id: number) => service.sendPasswordReset(id) })
}

export function useResetTwoFactor(service: UserService) {
  const refresh = useRefresh(service)
  return useMutation({ mutationFn: (id: number) => service.resetTwoFactor(id), onSuccess: refresh })
}
