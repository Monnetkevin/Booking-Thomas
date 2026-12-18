import { useQuery } from '@tanstack/react-query'
import { errorService, type ErrorService } from './errorService'

export function useApplicationErrors(service: ErrorService = errorService) {
  return useQuery({ queryKey: ['superadmin', 'errors'] as const, queryFn: () => service.recent() })
}
