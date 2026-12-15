/**
 * Délais en heures ouvrées (week-ends exclus), miroir de
 * App\Services\Service\DiverCity\BusinessHours côté API.
 */

/** Délai minimum entre la demande et le premier créneau, en heures ouvrées. */
export const MINIMUM_ADVANCE_BUSINESS_HOURS = 72

function isWeekend(date: Date): boolean {
  const day = date.getDay()
  return day === 0 || day === 6
}

/** Ajoute `hours` heures ouvrées à `from` : les samedis et dimanches ne comptent pas. */
export function addBusinessHours(from: Date, hours: number): Date {
  const cursor = new Date(from)
  let remaining = hours * 3600 * 1000

  while (remaining > 0) {
    if (isWeekend(cursor)) {
      cursor.setDate(cursor.getDate() + 1)
      cursor.setHours(0, 0, 0, 0)
      continue
    }
    const endOfDay = new Date(cursor)
    endOfDay.setHours(24, 0, 0, 0)
    const available = endOfDay.getTime() - cursor.getTime()
    if (remaining <= available) {
      return new Date(cursor.getTime() + remaining)
    }
    remaining -= available
    cursor.setTime(endOfDay.getTime())
  }

  return cursor
}

/**
 * Premier jour réservable (YYYY-MM-DD) : maintenant + 72h ouvrées. Le jour
 * lui-même peut n'être réservable qu'à partir d'une certaine heure, l'API
 * fait la vérification exacte.
 */
export function getEarliestBookableDate(now: Date = new Date()): string {
  const earliest = addBusinessHours(now, MINIMUM_ADVANCE_BUSINESS_HOURS)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${earliest.getFullYear()}-${pad(earliest.getMonth() + 1)}-${pad(earliest.getDate())}`
}
