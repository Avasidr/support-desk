import { describe, expect, it } from 'vitest'
import { duration, hierarchical } from '../src/utils/display'
import { maxBytes, validateFile } from '../src/utils/attachments'
import { chartDays, dayNumber } from '../src/utils/history'

describe('Dashboard values', () => {
  it('distinguishes an empty sample from a zero-second observation', () => {
    expect(duration(null)).toBe('Sin muestra')
    expect(duration(0)).toBe('0 s')
    expect(duration(3600)).toBe('1 h')
    expect(duration(93960)).toBe('1 d 2 h 6 min')
  })

  it('uses UTC day distances and supplies zeros around omitted ranges without changing the source', () => {
    const days = [
      { date: '2026-03-28', created: 1, closed: 0, reopened: 0 },
      { date: '2026-04-04', created: 0, closed: 1, reopened: 0 },
    ]
    expect(dayNumber(days[1]!.date) - dayNumber(days[0]!.date)).toBe(7)
    const plotted = chartDays(days, '2026-03-27', '2026-04-05')
    expect(plotted.map(day => day.date)).toEqual([
      '2026-03-27', '2026-03-28', '2026-03-29', '2026-04-03', '2026-04-04', '2026-04-05',
    ])
    expect(plotted.filter(day => day.created || day.closed || day.reopened)).toEqual(days)
    expect(chartDays([], '2026-01-01', '2026-12-31')).toEqual([])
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
