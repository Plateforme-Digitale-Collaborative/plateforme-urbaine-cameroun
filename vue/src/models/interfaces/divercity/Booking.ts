import type { SymfonyRelation } from '@/models/interfaces/SymfonyRelation'
import type { Space } from '@/models/interfaces/divercity/Space'
import type { FileObject } from '@/models/interfaces/object/FileObject'

export interface EventActivityType extends SymfonyRelation {
  id: number
  label: string
  shortLabel?: string
  color?: string
}

export interface InformationSource extends SymfonyRelation {
  id: number
  label: string
}

export interface BookingAttachment extends SymfonyRelation {
  id?: number
  fileObject: FileObject | string
  type: 'AGENDA' | 'RESOURCE_DOCUMENT' | 'OTHER'
}

/** Un jour d'une réservation : date (YYYY-MM-DD) et horaires (HH:mm). */
export interface BookingSlot {
  date: string
  startTime: string
  endTime: string
}

export interface Booking extends SymfonyRelation {
  id: string
  space: Space | string
  user?: BookingUser | string
  processingUser?: BookingUser | string | null
  status?: BookingStatus | string
  eventActivityType?: EventActivityType | string | null
  informationSource?: InformationSource | string | null
  title: string
  lastName: string
  firstName: string
  organization?: string
  /** Facultatif pour une réservation simplifiée. */
  role?: string | null
  email: string
  /** Facultatif pour une réservation simplifiée. */
  phone?: string | null
  /** Réservation simplifiée, saisie par un administrateur de l'espace. */
  isSimplified?: boolean
  /** Premier jour (résumé, calculé côté API). */
  date: string
  /** Dernier jour (résumé, calculé côté API). */
  endDate?: string
  /** Horaires du premier jour (résumé). */
  startTime: string
  endTime: string
  /** Un créneau par jour réservé, triés par date. */
  slots?: BookingSlot[]
  sameScheduleEveryDay?: boolean
  participantCount: number
  additionalInformation?: string
  refusalReason?: string | null
  cancellationReason?: string | null
  bookingAttachments: BookingAttachment[]
  resources?: (string | { '@id': string; name?: string })[]
  submittedAt?: string
  processedAt?: string | null
  /* Workflow de validation : champs exposés aux seuls gestionnaires de l'espace. */
  workflowStep?: BookingWorkflowStep | null
  /** Échéance de l'étape en cours (ISO 8601, heures ouvrées hors week-end). */
  workflowDeadline?: string | null
  workflowOverdue?: boolean
  forwardedAt?: string | null
  directionDecision?: 'ACCEPTEE' | 'REFUSEE' | null
  directionDecidedAt?: string | null
  directionRefusalReason?: string | null
}

/** Étapes du workflow : examen OM → décision Direction → notification du visiteur. */
export type BookingWorkflowStep = 'OFFICE_REVIEW' | 'DIRECTION_DECISION' | 'VISITOR_NOTIFICATION'

// Payload envoyé au POST — mêmes champs, attachments déjà résolus en IRI
export interface BookingSubmission {
  space: string
  eventActivityType?: string | null
  title: string
  lastName: string
  firstName: string
  organization?: string
  role?: string | null
  email: string
  phone?: string | null
  slots: BookingSlot[]
  participantCount: number
  additionalInformation?: string
  bookingAttachments: { fileObject: string; type: 'AGENDA' | 'RESOURCE_DOCUMENT' | 'OTHER' }[]
  /** Réservé aux administrateurs de l'espace. */
  isSimplified?: boolean
}

export interface SpaceAvailability {
  id: string
  date: string
  startTime: string
  endTime: string
  type: 'booking' | 'blocked_period'
  title?: string | null
  eventActivityTypeLabel?: string | null
  eventActivityTypeShortLabel?: string | null
  eventActivityTypeColor?: string | null
}

export interface BookingStatus extends SymfonyRelation {
  id: number
  code: string
  label: string
}

export interface BookingUser extends SymfonyRelation {
  id: number
  fullName: string
  email: string
}

export interface PublicBooking extends SymfonyRelation {
  id: string
  title: string
  date: string
  endDate?: string
  startTime: string
  endTime: string
  slots?: BookingSlot[]
  sameScheduleEveryDay?: boolean
  participantCount?: number
  organization?: string
  eventActivityType?: {
    id: string
    label: string
  }
}
