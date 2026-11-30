import { http, type HttpClient } from '@/lib/http'
import type { Amenity, AmenityInput, Apartment } from './types'

export interface AmenityService {
  catalog(): Promise<Amenity[]>
  create(input: AmenityInput): Promise<Amenity>
  update(id: number, input: AmenityInput): Promise<Amenity>
  remove(id: number): Promise<void>
  sync(apartmentId: number, amenityIds: number[]): Promise<Apartment>
}

export function createAmenityService(client: HttpClient): AmenityService {
  const unwrap = async <T>(promise: Promise<{ data: T }>) => (await promise).data

  return {
    catalog: () => unwrap(client.request('/admin/amenities')),
    create: (input) => unwrap(client.request('/admin/amenities', { method: 'POST', body: input })),
    update: (id, input) => unwrap(client.request(`/admin/amenities/${id}`, { method: 'PUT', body: input })),
    remove: (id) => client.request(`/admin/amenities/${id}`, { method: 'DELETE' }),
    sync: (apartmentId, amenityIds) =>
      unwrap(
        client.request(`/admin/apartments/${apartmentId}/amenities`, {
          method: 'PUT',
          body: { amenity_ids: amenityIds },
        }),
      ),
  }
}

export const amenityService = createAmenityService(http)
