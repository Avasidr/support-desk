import { describe, expect, it } from 'vitest'
import { duration, hierarchical } from '../src/utils/display'
import { maxBytes, validateFile } from '../src/utils/attachments'

describe('Dashboard values', () => {
  it('distinguishes an empty sample from a zero-second observation', () => {
    expect(duration(null)).toBe('Sin muestra')
    expect(duration(0)).toBe('0 s')
    expect(duration(3600)).toBe('1 h')
  })
})

describe('Department categories', () => {
  it('places children after their ancestors and handles unavailable parents', () => {
    const tree = hierarchical([
      { id: 2, parent_id: 1, name: 'Child' },
      { id: 1, parent_id: null, name: 'Root' },
      { id: 3, parent_id: 9, name: 'Orphan' },
    ])
    expect(tree.map(({ id, depth }) => [id, depth])).toEqual([[1, 0], [2, 1], [3, 0]])
  })
})

describe('Attachment input', () => {
  it('accepts supported international names at the inclusive size limit', () => {
    expect(validateFile({ name: 'Medición (7).TXT', size: maxBytes })).toBe('')
  })
  it('rejects empty or oversized files, ambiguous names and unsupported formats', () => {
    for (const [name, size] of [
      ['sample.txt', 0], ['sample.txt', maxBytes + 1], ['a.b.txt', 1], ['CON.txt', 1], ['sample.exe', 1],
    ] as const) {
      expect(validateFile({ name, size })).not.toBe('')
    }
  })
})
