import { describe, expect, it } from 'vitest'
import { indexFromScroll, isLoaded, stepIndex } from './photoViewer'

describe('stepIndex', () => {
  it('avance et recule d’une photo', () => {
    expect(stepIndex(2, 1, 5)).toBe(3)
    expect(stepIndex(2, -1, 5)).toBe(1)
  })

  it('s’arrête à la première et à la dernière photo', () => {
    expect(stepIndex(0, -1, 5)).toBe(0)
    expect(stepIndex(4, 1, 5)).toBe(4)
    expect(stepIndex(0, 1, 1)).toBe(0)
  })
})

describe('isLoaded', () => {
  it('charge la photo affichée et ses deux voisines seulement', () => {
    expect(isLoaded(4, 4)).toBe(true)
    expect(isLoaded(3, 4)).toBe(true)
    expect(isLoaded(5, 4)).toBe(true)
    expect(isLoaded(2, 4)).toBe(false)
    expect(isLoaded(6, 4)).toBe(false)
  })
})

describe('indexFromScroll', () => {
  it('déduit la photo affichée du défilement, à la plus proche', () => {
    expect(indexFromScroll(0, 375, 5)).toBe(0)
    expect(indexFromScroll(740, 375, 5)).toBe(2)
  })

  it('reste dans les bornes', () => {
    expect(indexFromScroll(9999, 375, 5)).toBe(4)
    expect(indexFromScroll(-20, 375, 5)).toBe(0)
    expect(indexFromScroll(100, 0, 5)).toBe(0)
  })
})
