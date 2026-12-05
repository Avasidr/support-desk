import type { HistoryDay } from '../types/dashboard'

export const historySeries = [
  { key: 'created', label: 'Tickets creados' },
  { key: 'closed', label: 'Cierres registrados' },
  { key: 'reopened', label: 'Reaperturas registradas' },
] as const

const millisecondsPerDay = 86400000

export function dayNumber(date: string) {
  return Date.parse(date + 'T00:00:00Z') / millisecondsPerDay
}

export function dayLabel(day: number) {
  return new Date(Math.round(day) * millisecondsPerDay).toISOString().slice(0, 10)
}

export function chartDays(days: HistoryDay[], from?: string, to?: string) {
  if (!days.length) return []
  const points: HistoryDay[] = []
  const zero = (day: number) => ({ date: dayLabel(day), created: 0, closed: 0, reopened: 0 })
  const first = dayNumber(days[0]!.date)
  let previous = from ? dayNumber(from) - 1 : first - 1
  for (const day of days) {
    const current = dayNumber(day.date)
    if (previous + 1 < current) {
      points.push(zero(previous + 1))
      if (previous + 2 < current) points.push(zero(current - 1))
    }
    points.push(day)
    previous = current
  }
  const end = to ? dayNumber(to) : previous
  if (end > previous) points.push(zero(previous + 1))
  if (end > previous + 1) points.push(zero(end))
  return points
}
