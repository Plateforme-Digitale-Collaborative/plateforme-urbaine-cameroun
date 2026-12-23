import type { SymfonyRelation } from '@/models/interfaces/SymfonyRelation'
import type { Space } from '@/models/interfaces/divercity/Space'

export interface BlockedPeriod extends SymfonyRelation {
  id: string
  space: Space | string
  date: string
  startTime: string
  endTime: string
  reason?: string | null
  recurrenceGroupId?: string | null
  createdAt?: string
}

export interface BlockedPeriodSubmission {
  space: string
  date: string
  startTime: string
  endTime: string
  reason?: string
  recurrenceGroupId?: string
}

/** Blocage d'une plage de dates (POST /api/divercity/blocked-periods/batch). */
export interface BlockedPeriodBatchSubmission {
  space: string
  startDate: string
  endDate: string
  /** 1 = lundi ... 7 = dimanche ; vide = tous les jours de la plage. */
  weekdays: number[]
  startTime: string
  endTime: string
  reason?: string
  /** true : aperçu seulement, rien n'est enregistré. */
  dryRun?: boolean
}

export interface BlockedPeriodBatchResult {
  /** Dates bloquées (ou qui le seront pour un aperçu), YYYY-MM-DD. */
  dates: string[]
  /** Dates ignorées : réservation acceptée ou créneau déjà bloqué. */
  skipped: { date: string; reason: 'booking' | 'already_blocked' }[]
  created: number
  recurrenceGroupId: string | null
}
