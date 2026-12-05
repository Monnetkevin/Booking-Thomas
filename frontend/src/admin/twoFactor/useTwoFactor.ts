import { useMutation, useQueryClient } from '@tanstack/react-query'
import { authKeys } from '@/admin/auth/keys'
import { twoFactorService, type TwoFactorService } from './twoFactorService'

export function useStartTwoFactor(service: TwoFactorService = twoFactorService) {
  return useMutation({ mutationFn: (password: string) => service.start(password) })
}

export function useConfirmTwoFactor(service: TwoFactorService = twoFactorService) {
  const queryClient = useQueryClient()
  // Le profil (two_factor_enabled, two_factor_setup_required) change : il est relu.
  return useMutation({ mutationFn: (code: string) => service.confirm(code), onSuccess: () => queryClient.invalidateQueries({ queryKey: authKeys.me }) })
}

export function useRegenerateRecoveryCodes(service: TwoFactorService = twoFactorService) {
  return useMutation({ mutationFn: (password: string) => service.regenerateRecoveryCodes(password) })
}
