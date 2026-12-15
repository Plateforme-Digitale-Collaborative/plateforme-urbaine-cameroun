<template>
  <section class="BookingWorkflowTimeline" v-if="rows.length">
    <div class="BookingWorkflowTimeline__header">
      <h3 class="BookingWorkflowTimeline__title">
        <v-icon icon="$clipboardCheckOutline" size="small" />
        {{ $t('divercity.admin.workflow.title') }}
      </h3>
      <v-chip
        v-if="booking.workflowStep && booking.workflowDeadline"
        size="small"
        variant="tonal"
        :color="booking.workflowOverdue ? 'main-red' : 'main-blue'"
      >
        <v-icon
          :icon="booking.workflowOverdue ? '$alertCircleOutline' : '$clockOutline'"
          start
          size="small"
        />
        {{
          booking.workflowOverdue
            ? `${$t('divercity.admin.workflow.overdue')} · ${formatDateTime(booking.workflowDeadline)}`
            : $t('divercity.admin.workflow.deadline', {
                date: formatDateTime(booking.workflowDeadline)
              })
        }}
      </v-chip>
    </div>

    <ol class="BookingWorkflowTimeline__list">
      <li
        v-for="row in rows"
        :key="row.label"
        class="BookingWorkflowTimeline__row"
        :class="`BookingWorkflowTimeline__row--${row.state}`"
      >
        <v-icon :icon="stateIcon(row.state)" size="18" class="BookingWorkflowTimeline__icon" />
        <div class="BookingWorkflowTimeline__text">
          <span class="BookingWorkflowTimeline__label">{{ row.label }}</span>
          <span class="BookingWorkflowTimeline__detail">{{ row.detail }}</span>
          <span v-if="row.reason" class="BookingWorkflowTimeline__reason">{{ row.reason }}</span>
        </div>
      </li>
    </ol>
    <v-divider class="BookingWorkflowTimeline__divider" />
  </section>
</template>

<script setup lang="ts">
import type { Booking } from '@/models/interfaces/divercity/Booking'
import { i18n } from '@/plugins/i18n'
import { computed } from 'vue'

type RowState = 'done' | 'refused' | 'current' | 'overdue' | 'todo'

interface Row {
  label: string
  detail: string
  state: RowState
  reason?: string | null
}

const props = defineProps<{ booking: Booking }>()

const t = (key: string, params: Record<string, unknown> = {}) =>
  i18n.t(`divercity.admin.workflow.${key}`, params)

function formatDateTime(value?: string | null): string {
  if (!value) return ''
  return new Date(value).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })
}

function stateIcon(state: RowState): string {
  switch (state) {
    case 'done':
      return '$checkCircle'
    case 'refused':
      return '$closeCircleOutline'
    case 'current':
      return '$clockOutline'
    case 'overdue':
      return '$alertCircleOutline'
    default:
      return '$checkboxBlankCircleOutline'
  }
}

/**
 * Étapes du circuit : examen par l'Office Manager → décision de la Direction
 * → notification du visiteur. Affiché pour les demandes entrées dans le
 * circuit (et les demandes spéciales), pas pour les réservations antérieures.
 */
const rows = computed<Row[]>(() => {
  const b = props.booking
  const statusCode = (b.status as { code?: string } | undefined)?.code
  const step = b.workflowStep ?? null
  const pending: RowState = b.workflowOverdue ? 'overdue' : 'current'
  const deadline = formatDateTime(b.workflowDeadline)
  const submitted: Row = {
    label: t('timeline.submitted'),
    detail: formatDateTime(b.submittedAt),
    state: 'done'
  }

  if (b.isSimplified && statusCode !== 'EN_ATTENTE' && !b.forwardedAt) {
    return [
      submitted,
      {
        label: t('timeline.officeReview'),
        detail: t('timeline.special', { date: formatDateTime(b.processedAt ?? b.submittedAt) }),
        state: 'done'
      }
    ]
  }

  if (!step && !b.forwardedAt) return []

  const office: Row = b.forwardedAt
    ? {
        label: t('timeline.officeReview'),
        detail: t('timeline.forwarded', { date: formatDateTime(b.forwardedAt) }),
        state: 'done'
      }
    : {
        label: t('timeline.officeReview'),
        detail: t('timeline.pendingOffice', { date: deadline }),
        state: pending
      }

  let direction: Row = {
    label: t('timeline.direction'),
    detail: t('timeline.notReached'),
    state: 'todo'
  }
  if (b.directionDecidedAt) {
    const accepted = b.directionDecision === 'ACCEPTEE'
    direction = {
      label: t('timeline.direction'),
      detail: t(accepted ? 'timeline.directionAccepted' : 'timeline.directionRefused', {
        date: formatDateTime(b.directionDecidedAt)
      }),
      state: accepted ? 'done' : 'refused',
      reason: accepted ? null : b.directionRefusalReason
    }
  } else if (step === 'DIRECTION_DECISION') {
    direction = {
      label: t('timeline.direction'),
      detail: t('timeline.pendingDirection', { date: deadline }),
      state: pending
    }
  }

  let notification: Row = {
    label: t('timeline.notification'),
    detail: t('timeline.notReached'),
    state: 'todo'
  }
  if (step === 'VISITOR_NOTIFICATION') {
    notification = {
      label: t('timeline.notification'),
      detail: t('timeline.pendingNotification', { date: deadline }),
      state: pending
    }
  } else if (b.directionDecidedAt && (statusCode === 'ACCEPTEE' || statusCode === 'REFUSEE')) {
    notification = {
      label: t('timeline.notification'),
      detail: t('timeline.notified', { date: formatDateTime(b.processedAt) }),
      state: 'done'
    }
  } else if (statusCode === 'ANNULEE') {
    notification = {
      label: t('timeline.notification'),
      detail: t('timeline.cancelled', { date: formatDateTime(b.processedAt) }),
      state: 'refused'
    }
  }

  return [submitted, office, direction, notification]
})
</script>

<style lang="scss" scoped>
.BookingWorkflowTimeline {
  margin-bottom: 0.5rem;

  &__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem;
    margin-bottom: 1rem;
  }

  &__title {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: $font-size-h5;
    color: rgb(var(--v-theme-main-blue));
  }

  &__list {
    list-style: none;
    padding: 0;
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  &__row {
    display: flex;
    align-items: flex-start;
    gap: 0.6rem;
    padding: 0.55rem 0.9rem;
    border: 1px solid rgb(var(--v-theme-main-grey));
    border-radius: 10px;

    &--done .BookingWorkflowTimeline__icon {
      color: rgb(var(--v-theme-main-green));
    }

    &--refused .BookingWorkflowTimeline__icon {
      color: rgb(var(--v-theme-main-red));
    }

    &--current {
      border-color: rgb(var(--v-theme-main-blue));

      .BookingWorkflowTimeline__icon {
        color: rgb(var(--v-theme-main-blue));
      }
    }

    &--overdue {
      border-color: rgb(var(--v-theme-main-red));
      background: rgba(var(--v-theme-main-red), 0.05);

      .BookingWorkflowTimeline__icon {
        color: rgb(var(--v-theme-main-red));
      }
    }

    &--todo {
      opacity: 0.55;
    }
  }

  &__icon {
    flex: none;
    margin-top: 1px;
  }

  &__divider {
    margin: 1.5rem 0;
  }

  &__text {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    min-width: 0;
  }

  &__label {
    font-size: 0.7rem;
    color: rgb(var(--v-theme-dark-grey));
  }

  &__detail {
    font-size: $font-size-sm;
    font-weight: 500;
  }

  &__reason {
    font-size: $font-size-sm;
    font-style: italic;
    white-space: pre-wrap;
    word-break: break-word;
  }
}
</style>
