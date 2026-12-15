<template>
  <div class="BookingScheduleStep">
    <!-- 1. Les dates -->
    <section class="BookingScheduleStep__section">
      <h3 class="BookingScheduleStep__sectionTitle">
        <span class="BookingScheduleStep__stepNumber">1</span>
        {{ $t('divercity.booking.schedule.datesTitle') }}
      </h3>
      <p class="BookingScheduleStep__hint">{{ $t('divercity.booking.schedule.datesHint') }}</p>
      <p v-if="!skipMinimumAdvance" class="BookingScheduleStep__hint">
        {{
          $t('divercity.booking.schedule.minimumAdvanceHint', {
            hours: MINIMUM_ADVANCE_BUSINESS_HOURS
          })
        }}
      </p>

      <div class="BookingScheduleStep__dates">
        <div class="Form__fieldCtn">
          <label class="Form__label required">{{
            $t('divercity.booking.schedule.startDate')
          }}</label>
          <BookingCalendarFilter
            :space-id="spaceId"
            :model-value="startDate"
            :min-date="skipMinimumAdvance ? null : earliestBookableDate"
            :range-start="startDate"
            :range-end="endDate"
            :placeholder="$t('divercity.booking.schedule.pickDate')"
            @update:model-value="onStartDateChange"
          />
        </div>
        <v-icon icon="$arrowRight" class="BookingScheduleStep__datesArrow" />
        <div class="Form__fieldCtn">
          <label class="Form__label required">{{ $t('divercity.booking.schedule.endDate') }}</label>
          <BookingCalendarFilter
            :space-id="spaceId"
            :model-value="endDate"
            :min-date="startDate"
            :range-start="startDate"
            :range-end="endDate"
            :disabled="!startDate"
            :placeholder="$t('divercity.booking.schedule.pickDate')"
            :error-messages="rangeError ?? undefined"
            @update:model-value="onEndDateChange"
          />
        </div>
      </div>

      <div v-if="dates.length" class="BookingScheduleStep__rangeSummary">
        <v-icon icon="$calendarOutline" size="18" />
        <span>
          <strong>{{ dayCountLabel }}</strong>
          · {{ rangeLabel }}
        </span>
      </div>
    </section>

    <!-- 2. Les horaires -->
    <section v-if="dates.length && !rangeError" class="BookingScheduleStep__section">
      <h3 class="BookingScheduleStep__sectionTitle">
        <span class="BookingScheduleStep__stepNumber">2</span>
        {{ $t('divercity.booking.schedule.hoursTitle') }}
      </h3>

      <!-- Choix du mode : uniquement s'il y a plusieurs jours -->
      <div v-if="dates.length > 1" class="BookingScheduleStep__modes">
        <button
          type="button"
          class="BookingScheduleStep__mode"
          :class="{ 'BookingScheduleStep__mode--active': sameSchedule }"
          @click="setSameSchedule(true)"
        >
          <v-icon icon="$clockOutline" />
          <span class="BookingScheduleStep__modeTitle">{{
            $t('divercity.booking.schedule.sameHours')
          }}</span>
          <span class="BookingScheduleStep__modeHint">{{
            $t('divercity.booking.schedule.sameHoursHint')
          }}</span>
        </button>
        <button
          type="button"
          class="BookingScheduleStep__mode"
          :class="{ 'BookingScheduleStep__mode--active': !sameSchedule }"
          @click="setSameSchedule(false)"
        >
          <v-icon icon="$calendarOutline" />
          <span class="BookingScheduleStep__modeTitle">{{
            $t('divercity.booking.schedule.perDayHours')
          }}</span>
          <span class="BookingScheduleStep__modeHint">{{
            $t('divercity.booking.schedule.perDayHoursHint')
          }}</span>
        </button>
      </div>

      <!-- Mêmes horaires pour tous les jours -->
      <div v-if="sameSchedule" class="BookingScheduleStep__commonHours">
        <div class="Form__fieldCtn">
          <label class="Form__label required">{{ $t('divercity.booking.fields.startTime') }}</label>
          <v-select
            density="compact"
            variant="outlined"
            hide-details="auto"
            :items="startTimeOptions"
            :model-value="commonHours.startTime"
            :error-messages="showErrors && !commonHours.startTime ? requiredMessage : undefined"
            @update:model-value="(v: string) => updateCommon('startTime', v)"
          />
        </div>
        <div class="Form__fieldCtn">
          <label class="Form__label required">{{ $t('divercity.booking.fields.endTime') }}</label>
          <v-select
            density="compact"
            variant="outlined"
            hide-details="auto"
            :items="endTimeOptions(commonHours.startTime)"
            :model-value="commonHours.endTime"
            :error-messages="
              showErrors && !commonHours.endTime
                ? requiredMessage
                : commonHoursInvalid
                  ? $t('divercity.booking.schedule.endBeforeStart')
                  : undefined
            "
            @update:model-value="(v: string) => updateCommon('endTime', v)"
          />
        </div>
        <div class="Form__fieldCtn">
          <label class="Form__label">{{ $t('divercity.booking.schedule.perDay') }}</label>
          <v-text-field
            density="compact"
            variant="outlined"
            hide-details
            readonly
            disabled
            :model-value="formatMinutes(getSlotMinutes(commonHours))"
          />
        </div>
      </div>

      <!-- Horaires jour par jour -->
      <div v-else class="BookingScheduleStep__days">
        <div class="BookingScheduleStep__daysToolbar">
          <span>{{ $t('divercity.booking.schedule.perDayIntro') }}</span>
          <v-btn
            variant="text"
            size="small"
            color="main-blue"
            :disabled="!canCopyFirstDay"
            @click="copyFirstDayToAll"
          >
            {{ $t('divercity.booking.schedule.copyFirstDay') }}
          </v-btn>
        </div>

        <div
          v-for="day in dayRows"
          :key="day.date"
          class="BookingScheduleStep__day"
          :class="{
            'BookingScheduleStep__day--conflict': day.conflict,
            'BookingScheduleStep__day--weekend': day.isWeekend
          }"
        >
          <div class="BookingScheduleStep__dayLabel">
            <span class="BookingScheduleStep__dayName">{{ day.weekday }}</span>
            <span class="BookingScheduleStep__dayDate">{{ day.label }}</span>
          </div>
          <v-select
            class="BookingScheduleStep__dayTime"
            density="compact"
            variant="outlined"
            hide-details="auto"
            :label="$t('divercity.booking.schedule.from')"
            :items="startTimeOptions"
            :model-value="day.startTime"
            :error-messages="showErrors && !day.startTime ? requiredMessage : undefined"
            @update:model-value="(v: string) => updateDay(day.date, 'startTime', v)"
          />
          <v-select
            class="BookingScheduleStep__dayTime"
            density="compact"
            variant="outlined"
            hide-details="auto"
            :label="$t('divercity.booking.schedule.to')"
            :items="endTimeOptions(day.startTime)"
            :model-value="day.endTime"
            :error-messages="
              showErrors && !day.endTime
                ? requiredMessage
                : day.invalid
                  ? $t('divercity.booking.schedule.endBeforeStart')
                  : undefined
            "
            @update:model-value="(v: string) => updateDay(day.date, 'endTime', v)"
          />
          <span class="BookingScheduleStep__dayDuration">{{ day.duration }}</span>
          <div v-if="day.occupied.length" class="BookingScheduleStep__dayOccupied">
            <v-chip
              v-for="slot in day.occupied"
              :key="slot.id"
              size="x-small"
              :color="slot.type === 'blocked_period' ? 'main-grey' : 'main-red'"
              variant="tonal"
            >
              {{ $t('divercity.booking.schedule.occupied') }} {{ slot.startTime }}-{{
                slot.endTime
              }}
            </v-chip>
          </div>
        </div>
      </div>
    </section>

    <!-- 3. Récapitulatif -->
    <section v-if="slots.length" class="BookingScheduleStep__summary">
      <v-progress-linear v-if="isLoadingAvailability" indeterminate color="main-blue" />
      <v-alert v-if="conflictDays.length" type="warning" variant="tonal" density="compact">
        {{ $t('divercity.booking.schedule.conflicts') }}
        <ul class="BookingScheduleStep__conflictList">
          <li v-for="day in conflictDays" :key="day.date">
            {{ day.weekday }} {{ day.label }} :
            <span v-for="(slot, i) in day.conflicts" :key="slot.id">
              {{ i > 0 ? ', ' : '' }}{{ slot.startTime }}-{{ slot.endTime }} ({{
                slot.type === 'blocked_period'
                  ? $t('divercity.booking.availability.blocked')
                  : $t('divercity.booking.availability.legend.booking').toLowerCase()
              }})
            </span>
          </li>
        </ul>
      </v-alert>
      <v-alert v-else-if="isComplete" type="success" variant="tonal" density="compact">
        {{ summaryLabel }}
      </v-alert>
      <div
        v-if="sameSchedule && dates.length > 1 && commonOccupiedDays.length && !conflictDays.length"
        class="mt-2"
      >
        <p class="BookingScheduleStep__hint">
          {{ $t('divercity.booking.schedule.alreadyOccupied') }}
        </p>
        <div class="BookingScheduleStep__dayOccupied">
          <v-chip
            v-for="day in commonOccupiedDays"
            :key="day.date"
            size="x-small"
            variant="tonal"
            color="main-blue"
          >
            {{ day.weekday }} {{ day.label }} :
            {{ day.occupied.map((s) => `${s.startTime}-${s.endTime}`).join(', ') }}
          </v-chip>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup lang="ts">
import {
  getEarliestBookableDate,
  MINIMUM_ADVANCE_BUSINESS_HOURS
} from '@/services/utils/divercity/businessHours'
import { computed, ref, watch } from 'vue'
import { i18n } from '@/plugins/i18n'
import type { BookingSlot, SpaceAvailability } from '@/models/interfaces/divercity/Booking'
import { SpacesService } from '@/services/divercity/SpacesService'
import { getHalfHourTimeOptions } from '@/services/utils/divercity/timeSlots'
import {
  formatIsoDate,
  formatMinutes,
  getDatesBetween,
  getSlotMinutes,
  isoToLocalDate
} from '@/services/utils/divercity/bookingPeriod'
import BookingCalendarFilter from '../BookingCalendarFilter.vue'

/** Nombre maximum de jours par réservation (aligné sur Booking::MAX_SLOTS côté API). */
const MAX_DAYS = 31

const props = defineProps<{
  spaceId: string
  /** Créneaux choisis, un par jour (v-model). */
  modelValue: BookingSlot[]
  /** Réservation en cours de modification : ses propres créneaux ne sont pas des conflits. */
  excludeBookingId?: string | null
  /** Affiche les erreurs de saisie (après une tentative de validation). */
  showErrors?: boolean
  /** Demande spéciale (réservation simplifiée) : pas de délai minimum de 72h ouvrées. */
  skipMinimumAdvance?: boolean
}>()

// Premier jour sélectionnable : aujourd'hui + 72h ouvrées (week-ends exclus).
const earliestBookableDate = getEarliestBookableDate()

const emit = defineEmits<{
  'update:modelValue': [slots: BookingSlot[]]
  'update:hasConflict': [hasConflict: boolean]
}>()

type Hours = { startTime: string; endTime: string }

const timeOptions = getHalfHourTimeOptions()
const startTimeOptions = timeOptions.slice(0, -1)
const requiredMessage = i18n.t('forms.errorMessages.required')

const startDate = ref<string | null>(null)
const endDate = ref<string | null>(null)
const sameSchedule = ref(true)
const commonHours = ref<Hours>({ startTime: '', endTime: '' })
/** Horaires par date ISO : conservés même si la plage change, pour ne rien perdre. */
const hoursByDate = ref<Record<string, Hours>>({})

// --- Initialisation depuis le v-model (modification, créneau présélectionné) ---
let lastEmitted = ''
function slotsKey(slots: BookingSlot[]): string {
  return slots.map((s) => `${s.date} ${s.startTime}-${s.endTime}`).join('|')
}

watch(
  () => props.modelValue,
  (slots) => {
    if (!slots?.length || slotsKey(slots) === lastEmitted) return
    const sorted = [...slots].sort((a, b) => a.date.localeCompare(b.date))
    startDate.value = sorted[0].date
    endDate.value = sorted[sorted.length - 1].date
    hoursByDate.value = Object.fromEntries(
      sorted.map((s) => [s.date, { startTime: s.startTime, endTime: s.endTime }])
    )
    const first = sorted[0]
    sameSchedule.value = sorted.every(
      (s) => s.startTime === first.startTime && s.endTime === first.endTime
    )
    commonHours.value = { startTime: first.startTime, endTime: first.endTime }
  },
  { immediate: true }
)

// --- Dates ---
const rangeError = computed(() => {
  if (!startDate.value || !endDate.value) return null
  if (endDate.value < startDate.value)
    return i18n.t('divercity.booking.schedule.endBeforeStartDate')
  if (getDatesBetween(startDate.value, endDate.value).length > MAX_DAYS) {
    return i18n.t('divercity.booking.schedule.tooManyDays', { max: MAX_DAYS })
  }
  return null
})

const dates = computed(() =>
  startDate.value && endDate.value && !rangeError.value
    ? getDatesBetween(startDate.value, endDate.value)
    : []
)

const rangeLabel = computed(() => {
  if (!dates.value.length) return ''
  const first = dates.value[0]
  const last = dates.value[dates.value.length - 1]
  const format: Intl.DateTimeFormatOptions = { weekday: 'long', day: 'numeric', month: 'long' }
  return first === last
    ? formatIsoDate(first, format)
    : i18n.t('divercity.booking.schedule.fromTo', {
        start: formatIsoDate(first, format),
        end: formatIsoDate(last, format)
      })
})

function onStartDateChange(iso: string) {
  startDate.value = iso
  // Choisir une date de début propose d'emblée une réservation d'un jour ;
  // la date de fin reste modifiable.
  if (!endDate.value || endDate.value < iso) {
    endDate.value = iso
  }
}

function onEndDateChange(iso: string) {
  endDate.value = iso
}

// --- Horaires ---
function endTimeOptions(startTime: string): string[] {
  return startTime ? timeOptions.filter((t) => t > startTime) : timeOptions.slice(1)
}

function hoursFor(date: string): Hours {
  return hoursByDate.value[date] ?? { startTime: '', endTime: '' }
}

function updateCommon(key: keyof Hours, value: string) {
  commonHours.value = { ...commonHours.value, [key]: value }
  // L'heure de fin ne peut pas précéder l'heure de début : on la réinitialise.
  if (key === 'startTime' && commonHours.value.endTime && commonHours.value.endTime <= value) {
    commonHours.value.endTime = ''
  }
}

function updateDay(date: string, key: keyof Hours, value: string) {
  const hours = { ...hoursFor(date), [key]: value }
  if (key === 'startTime' && hours.endTime && hours.endTime <= value) {
    hours.endTime = ''
  }
  hoursByDate.value = { ...hoursByDate.value, [date]: hours }
}

function setSameSchedule(value: boolean) {
  if (value === sameSchedule.value) return
  if (!value) {
    // Passage en « horaires différents » : chaque jour sans horaire part des horaires communs.
    const next = { ...hoursByDate.value }
    for (const date of dates.value) {
      if (!next[date]?.startTime && !next[date]?.endTime) {
        next[date] = { ...commonHours.value }
      }
    }
    hoursByDate.value = next
  } else {
    // Retour aux « mêmes horaires » : on repart des horaires du premier jour.
    const first = dates.value.length ? hoursFor(dates.value[0]) : null
    if (first && (first.startTime || first.endTime)) commonHours.value = { ...first }
  }
  sameSchedule.value = value
}

const canCopyFirstDay = computed(() => {
  const first = dates.value.length ? hoursFor(dates.value[0]) : null
  return !!first?.startTime && !!first?.endTime && dates.value.length > 1
})

function copyFirstDayToAll() {
  const first = hoursFor(dates.value[0])
  hoursByDate.value = {
    ...hoursByDate.value,
    ...Object.fromEntries(dates.value.map((d) => [d, { ...first }]))
  }
}

const commonHoursInvalid = computed(
  () =>
    !!commonHours.value.startTime &&
    !!commonHours.value.endTime &&
    commonHours.value.endTime <= commonHours.value.startTime
)

// --- Créneaux émis (un par jour) ---
const slots = computed<BookingSlot[]>(() =>
  dates.value.map((date) => {
    const hours = sameSchedule.value ? commonHours.value : hoursFor(date)
    return { date, startTime: hours.startTime, endTime: hours.endTime }
  })
)

watch(
  slots,
  (value) => {
    lastEmitted = slotsKey(value)
    emit('update:modelValue', value)
  },
  { deep: true }
)

const isComplete = computed(
  () =>
    slots.value.length > 0 &&
    slots.value.every((s) => s.startTime && s.endTime && s.endTime > s.startTime)
)

const totalMinutes = computed(() =>
  slots.value.reduce((total, slot) => total + getSlotMinutes(slot), 0)
)

const dayCountLabel = computed(() =>
  dates.value.length === 1
    ? i18n.t('divercity.booking.schedule.dayCountOne')
    : i18n.t('divercity.booking.schedule.dayCount', { count: dates.value.length })
)

const summaryLabel = computed(() =>
  slots.value.length === 1
    ? i18n.t('divercity.booking.schedule.summaryOne', { total: formatMinutes(totalMinutes.value) })
    : i18n.t('divercity.booking.schedule.summary', {
        count: slots.value.length,
        total: formatMinutes(totalMinutes.value)
      })
)

// --- Disponibilités de l'espace sur la plage choisie ---
const availability = ref<SpaceAvailability[]>([])
const isLoadingAvailability = ref(false)

watch(
  () => [props.spaceId, dates.value[0], dates.value[dates.value.length - 1]] as const,
  async ([spaceId, first, last]) => {
    if (!spaceId || !first || !last) {
      availability.value = []
      return
    }
    isLoadingAvailability.value = true
    try {
      availability.value = await SpacesService.getSpaceAvailability(spaceId, first, last)
    } catch {
      availability.value = []
    } finally {
      isLoadingAvailability.value = false
    }
  },
  { immediate: true }
)

const occupiedByDate = computed(() => {
  const result: Record<string, SpaceAvailability[]> = {}
  for (const slot of availability.value) {
    // Les créneaux de la réservation en cours de modification ne comptent pas
    // (id "booking-{uuid}-{date}" côté API).
    if (
      props.excludeBookingId &&
      slot.type === 'booking' &&
      slot.id.startsWith(`booking-${props.excludeBookingId}`)
    ) {
      continue
    }
    const date = slot.date.split('T')[0]
    ;(result[date] ??= []).push(slot)
  }
  for (const list of Object.values(result)) {
    list.sort((a, b) => a.startTime.localeCompare(b.startTime))
  }
  return result
})

function conflictsFor(slot: BookingSlot): SpaceAvailability[] {
  if (!slot.startTime || !slot.endTime) return []
  return (occupiedByDate.value[slot.date] ?? []).filter(
    (o) => slot.startTime < o.endTime && o.startTime < slot.endTime
  )
}

const dayRows = computed(() =>
  slots.value.map((slot) => {
    const conflicts = conflictsFor(slot)
    const day = isoToLocalDate(slot.date).getDay()
    return {
      ...slot,
      weekday: formatIsoDate(slot.date, { weekday: 'short' }),
      label: formatIsoDate(slot.date, { day: 'numeric', month: 'short' }),
      isWeekend: day === 0 || day === 6,
      duration: formatMinutes(getSlotMinutes(slot)),
      invalid: !!slot.startTime && !!slot.endTime && slot.endTime <= slot.startTime,
      occupied: occupiedByDate.value[slot.date] ?? [],
      conflicts,
      conflict: conflicts.length > 0
    }
  })
)

const conflictDays = computed(() => dayRows.value.filter((d) => d.conflict))
const commonOccupiedDays = computed(() => dayRows.value.filter((d) => d.occupied.length))

watch(
  () => conflictDays.value.length > 0,
  (value) => emit('update:hasConflict', value),
  { immediate: true }
)
</script>

<style lang="scss">
.BookingScheduleStep {
  display: flex;
  flex-direction: column;
  gap: 2rem;

  &__section {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  &__sectionTitle {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 1.05rem;
    font-weight: 600;
    margin: 0;
  }

  &__stepNumber {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.6rem;
    height: 1.6rem;
    border-radius: 50%;
    background-color: rgb(var(--v-theme-main-blue));
    color: white;
    font-size: 0.85rem;
  }

  &__hint {
    margin: 0;
    font-size: 0.875rem;
    color: rgba(var(--v-theme-on-surface), 0.65);
  }

  &__dates {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: 1rem;

    @media (max-width: 600px) {
      grid-template-columns: 1fr;
    }
  }

  &__datesArrow {
    margin-top: 1.5rem;
    color: rgb(var(--v-theme-main-grey));

    @media (max-width: 600px) {
      display: none;
    }
  }

  &__rangeSummary {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.6rem 0.9rem;
    border-radius: 8px;
    background-color: rgba(var(--v-theme-main-blue), 0.08);
    font-size: 0.925rem;

    span::first-letter {
      text-transform: uppercase;
    }
  }

  &__modes {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.75rem;

    @media (max-width: 600px) {
      grid-template-columns: 1fr;
    }
  }

  &__mode {
    display: grid;
    grid-template-columns: auto 1fr;
    column-gap: 0.75rem;
    row-gap: 0.15rem;
    align-items: center;
    text-align: left;
    padding: 0.9rem 1rem;
    border: 2px solid rgba(var(--v-theme-main-grey), 0.4);
    border-radius: 10px;
    background: white;
    cursor: pointer;
    transition:
      border-color 0.15s,
      background-color 0.15s;

    .v-icon {
      grid-row: span 2;
      color: rgb(var(--v-theme-main-grey));
    }

    &:hover {
      border-color: rgb(var(--v-theme-main-blue));
    }

    &--active {
      border-color: rgb(var(--v-theme-main-blue));
      background-color: rgba(var(--v-theme-main-blue), 0.06);

      .v-icon {
        color: rgb(var(--v-theme-main-blue));
      }
    }
  }

  &__modeTitle {
    font-weight: 600;
  }

  &__modeHint {
    font-size: 0.8rem;
    color: rgba(var(--v-theme-on-surface), 0.65);
  }

  &__commonHours {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1rem;

    @media (max-width: 600px) {
      grid-template-columns: 1fr;
    }
  }

  &__days {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
  }

  &__daysToolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.5rem;
    font-size: 0.875rem;
    color: rgba(var(--v-theme-on-surface), 0.65);
  }

  &__day {
    display: grid;
    grid-template-columns: 7rem 1fr 1fr 4rem;
    align-items: center;
    gap: 0.75rem;
    padding: 0.6rem 0.75rem;
    border: 1px solid rgba(var(--v-theme-main-grey), 0.35);
    border-left: 4px solid rgb(var(--v-theme-main-blue));
    border-radius: 8px;

    &--weekend {
      background-color: rgba(var(--v-theme-main-grey), 0.06);
    }

    &--conflict {
      border-left-color: rgb(var(--v-theme-main-red));
      background-color: rgba(var(--v-theme-main-red), 0.05);
    }

    @media (max-width: 600px) {
      grid-template-columns: 1fr 1fr;

      .BookingScheduleStep__dayLabel {
        grid-column: span 2;
        flex-direction: row;
        gap: 0.4rem;
      }
    }
  }

  &__dayLabel {
    display: flex;
    flex-direction: column;
    line-height: 1.2;
  }

  &__dayName {
    font-weight: 600;
    text-transform: capitalize;
  }

  &__dayDate {
    font-size: 0.85rem;
    color: rgba(var(--v-theme-on-surface), 0.65);
  }

  &__dayDuration {
    font-size: 0.85rem;
    font-weight: 600;
    text-align: right;
    color: rgb(var(--v-theme-main-blue));
  }

  &__dayOccupied {
    grid-column: 1 / -1;
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
  }

  &__summary .v-alert {
    font-style: normal;
    text-decoration: none;

    * {
      font-style: normal;
      text-decoration: none;
    }
  }

  &__conflictList {
    margin: 0.25rem 0 0 1.25rem;

    li::first-letter {
      text-transform: uppercase;
    }
  }
}
</style>
