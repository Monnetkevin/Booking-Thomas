import { useQuery } from '@tanstack/react-query'
import { securityLogService, type SecurityLogService } from './securityLogService'

export function useSecurityLog(service: SecurityLogService = securityLogService) {
  return useQuery({ queryKey: ['superadmin', 'security-events'] as const, queryFn: () => service.recent() })
}
