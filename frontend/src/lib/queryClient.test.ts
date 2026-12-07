import { afterEach, describe, expect, it } from 'vitest'
import { authKeys } from '@/admin/auth/keys'
import { ApiError } from './api'
import { queryClient } from './queryClient'

describe('erreurs globales des requêtes', () => {
  afterEach(() => queryClient.clear())

  it('relit le profil quand l’API exige d’activer la double authentification', async () => {
    queryClient.setQueryData(authKeys.me, { two_factor_setup_required: false })

    await queryClient
      .fetchQuery({ queryKey: ['admin', 'reservations'], queryFn: () => Promise.reject(new ApiError(403, { code: 'two_factor_setup_required' })), retry: false })
      .catch(() => undefined)

    expect(queryClient.getQueryState(authKeys.me)?.isInvalidated).toBe(true)
  })

  it('oublie le compte connecté quand la session a expiré', async () => {
    queryClient.setQueryData(authKeys.me, { id: 1 })

    await queryClient.fetchQuery({ queryKey: ['admin', 'reservations'], queryFn: () => Promise.reject(new ApiError(401, null)), retry: false }).catch(() => undefined)

    expect(queryClient.getQueryData(authKeys.me)).toBeNull()
  })
})
