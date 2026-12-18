import { describe, expect, it, vi } from 'vitest'
import type { HttpClient } from '@/lib/http'
import { createAmenityService } from './amenityService'

describe('service des équipements', () => {
  it('lit, crée, renomme, supprime et coche aux bons endpoints', async () => {
    const request = vi.fn(async <T,>() => ({ data: [] }) as T)
    const service = createAmenityService({ request } as HttpClient)
    const input = { label_fr: 'Jacuzzi', label_en: null }

    await service.catalog()
    await service.create(input)
    await service.update(4, input)
    await service.remove(4)
    await service.sync(2, [4])

    expect(request.mock.calls).toEqual([
      ['/admin/amenities'],
      ['/admin/amenities', { method: 'POST', body: input }],
      ['/admin/amenities/4', { method: 'PUT', body: input }],
      ['/admin/amenities/4', { method: 'DELETE' }],
      ['/admin/apartments/2/amenities', { method: 'PUT', body: { amenity_ids: [4] } }],
    ])
  })
})
