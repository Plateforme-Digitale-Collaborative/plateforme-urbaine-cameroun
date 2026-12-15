import type { BookingSlot } from '@/models/interfaces/divercity/Booking'

/**
 * Utilitaires d'affichage des réservations sur un ou plusieurs jours.
 * Une réservation porte un créneau (date + horaires) par jour réservé.
 */

interface BookingLike {
  date: string
  endDate?: string
  startTime: string
  endTime: string
  slots?: BookingSlot[]
}

/** Créneaux d'une réservation, avec repli sur le résumé si l'API n'en renvoie pas. */
export function getBookingSlots(booking: BookingLike): BookingSlot[] {
  if (booking.slots?.length) {
    return [...booking.slots].sort((a, b) => a.date.localeCompare(b.date))
  }
  return booking.date
    ? [{ date: booking.date, startTime: booking.startTime, endTime: booking.endTime }]
    : []
}

/** Date ISO (YYYY-MM-DD) → Date locale à minuit, sans décalage de fuseau. */
export function isoToLocalDate(iso: string): Date {
  const [year, month, day] = iso.split('-').map(Number)
  return new Date(year, month - 1, day)
}

/** Date locale → ISO (YYYY-MM-DD). */
export function localDateToIso(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(
    date.getDate()
  ).padStart(2, '0')}`
}

/** Toutes les dates ISO de start à end inclus. */
export function getDatesBetween(start: string, end: string): string[] {
  if (!start || !end || end < start) return []
  const dates: string[] = []
  const cursor = isoToLocalDate(start)
  const last = isoToLocalDate(end)
  while (cursor <= last) {
    dates.push(localDateToIso(cursor))
    cursor.setDate(cursor.getDate() + 1)
  }
  return dates
}

export function formatIsoDate(
  iso: string,
  format: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'long', year: 'numeric' }
): string {
  return isoToLocalDate(iso).toLocaleDateString('fr-FR', format)
}

/** « 12 janvier 2027 » ou « du 12 janvier au 14 janvier 2027 ». */
export function formatBookingPeriod(booking: BookingLike): string {
  const slots = getBookingSlots(booking)
  if (!slots.length) return ''
  const first = slots[0].date
  const last = slots[slots.length - 1].date
  if (first === last) return formatIsoDate(first)
  const sameYear = first.slice(0, 4) === last.slice(0, 4)
  const startLabel = formatIsoDate(
    first,
    sameYear
      ? { day: 'numeric', month: 'long' }
      : { day: 'numeric', month: 'long', year: 'numeric' }
  )
  return `du ${startLabel} au ${formatIsoDate(last)}`
}

export function timeToMinutes(time: string): number {
  const [h, m] = time.split(':').map(Number)
  return h * 60 + m
}

/** Durée en minutes d'un créneau (0 si incomplet ou incohérent). */
export function getSlotMinutes(slot: Partial<BookingSlot>): number {
  if (!slot.startTime || !slot.endTime) return 0
  return Math.max(timeToMinutes(slot.endTime) - timeToMinutes(slot.startTime), 0)
}

/** 90 → « 1h30 ». */
export function formatMinutes(minutes: number): string {
  if (minutes <= 0) return ''
  return `${Math.floor(minutes / 60)}h${String(minutes % 60).padStart(2, '0')}`
}

/** « 09:00 - 16:00 » si tous les jours ont les mêmes horaires, sinon null. */
export function getCommonHours(booking: BookingLike): string | null {
  const slots = getBookingSlots(booking)
  if (!slots.length) return null
  const first = `${slots[0].startTime} - ${slots[0].endTime}`
  return slots.every((s) => `${s.startTime} - ${s.endTime}` === first) ? first : null
}

/** Horaires lisibles : « 09:00 - 16:00 » ou « Horaires variables selon les jours ». */
export function formatBookingHours(booking: BookingLike): string {
  return getCommonHours(booking) ?? 'Horaires variables selon les jours'
}

/** Détail jour par jour : « lun. 12 janv. : 09:00 - 12:00 », une ligne par jour. */
export function formatBookingSlotLines(booking: BookingLike): string {
  return getBookingSlots(booking)
    .map(
      (slot) =>
        `${formatIsoDate(slot.date, { weekday: 'short', day: 'numeric', month: 'short' })} : ${
          slot.startTime
        } - ${slot.endTime}`
    )
    .join('\n')
}

/**
 * Version courte pour les tableaux : « 12/01/2027 », « 12 → 14/01/2027 »
 * (même mois) ou « 30/01 → 02/02/2027 ».
 */
export function formatBookingPeriodShort(booking: BookingLike): string {
  const slots = getBookingSlots(booking)
  if (!slots.length) return ''
  const first = slots[0].date
  const last = slots[slots.length - 1].date
  const full = (iso: string) => iso.split('-').reverse().join('/')
  if (first === last) return full(first)
  let startLabel = full(first)
  if (first.slice(0, 7) === last.slice(0, 7)) startLabel = full(first).slice(0, 2)
  else if (first.slice(0, 4) === last.slice(0, 4)) startLabel = full(first).slice(0, 5)
  return `${startLabel} → ${full(last)}`
}

/** Horaires courts : « 09:00 - 16:00 » ou « Variables (3 j) ». */
export function formatBookingHoursShort(booking: BookingLike): string {
  return getCommonHours(booking) ?? `Variables (${getBookingSlots(booking).length} j)`
}
