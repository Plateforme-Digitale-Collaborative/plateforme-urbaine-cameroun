<template>
  <div class="AdminPanel BlockedPeriodsPanel" v-if="space">
    <h2 class="BlockedPeriodsPanel__title">{{ $t('admin.panelDiverCityBlockedPeriods') }}</h2>

    <div class="BlockedPeriodsPanel__layout">
      <!-- Calendrier de vue globale des périodes bloquées -->
      <div class="BlockedPeriodsPanel__calendarCtn">
        <VCDatePicker ref="calendarRef" v-model="selectedDate" :attributes="calendarAttributes" />
        <p v-if="preview?.dates.length" class="BlockedPeriodsPanel__hint">
          {{ $t('divercity.blockedPeriods.preview.calendarLegend') }}
        </p>
      </div>

      <div class="BlockedPeriodsPanel__form">
        <h3>{{ $t('divercity.blockedPeriods.addTitle') }}</h3>

        <!-- 1. Plage de dates : une seule journée si « Au » est vide ou identique -->
        <div class="BlockedPeriodsPanel__timeRow">
          <v-text-field
            type="date"
            density="compact"
            variant="outlined"
            hide-details
            v-model="form.startDate"
            :min="todayIso"
            :label="$t('divercity.blockedPeriods.fields.startDate')"
          />
          <v-text-field
            type="date"
            density="compact"
            variant="outlined"
            hide-details
            v-model="form.endDate"
            :min="form.startDate || todayIso"
            :label="$t('divercity.blockedPeriods.fields.endDate')"
          />
        </div>
        <p class="BlockedPeriodsPanel__hint">{{ $t('divercity.blockedPeriods.rangeHint') }}</p>

        <!-- 2. Jours de la semaine concernés (plage de plusieurs jours) -->
        <div v-if="isRange" class="BlockedPeriodsPanel__weekdays">
          <label class="Form__label">{{ $t('divercity.blockedPeriods.fields.weekdays') }}</label>
          <div class="BlockedPeriodsPanel__weekdayChips">
            <v-chip
              v-for="day in WEEKDAYS"
              :key="day.value"
              :color="form.weekdays.includes(day.value) ? 'main-red' : undefined"
              :variant="form.weekdays.includes(day.value) ? 'flat' : 'outlined'"
              size="small"
              @click="toggleWeekday(day.value)"
            >
              {{ day.label }}
            </v-chip>
          </div>
          <div class="BlockedPeriodsPanel__presets">
            <v-btn size="x-small" variant="text" @click="form.weekdays = [1, 2, 3, 4, 5, 6, 7]">
              {{ $t('divercity.blockedPeriods.presets.everyDay') }}
            </v-btn>
            <v-btn size="x-small" variant="text" @click="form.weekdays = [1, 2, 3, 4, 5]">
              {{ $t('divercity.blockedPeriods.presets.weekdays') }}
            </v-btn>
            <v-btn size="x-small" variant="text" @click="form.weekdays = [6, 7]">
              {{ $t('divercity.blockedPeriods.presets.weekend') }}
            </v-btn>
          </div>
        </div>

        <!-- 3. Horaires -->
        <v-checkbox
          v-model="form.allDay"
          :label="$t('divercity.blockedPeriods.fields.allDay')"
          density="compact"
          hide-details
        />
        <div v-if="!form.allDay" class="BlockedPeriodsPanel__timeRow">
          <v-select
            v-model="form.startTime"
            :items="timeOptions"
            density="compact"
            variant="outlined"
            hide-details
            :label="$t('divercity.booking.fields.startTime')"
          />
          <v-select
            v-model="form.endTime"
            :items="timeOptions"
            density="compact"
            variant="outlined"
            hide-details
            :label="$t('divercity.booking.fields.endTime')"
          />
        </div>

        <div class="Form__fieldCtn">
          <label class="Form__label">{{ $t('divercity.blockedPeriods.fields.reason') }}</label>
          <v-text-field density="compact" variant="outlined" hide-details v-model="form.reason" />
        </div>

        <!-- 4. Aperçu calculé par l'API (mêmes règles qu'à l'enregistrement) -->
        <div v-if="preview" class="BlockedPeriodsPanel__preview">
          <p class="BlockedPeriodsPanel__previewCount">
            {{ $t('divercity.blockedPeriods.preview.count', preview.dates.length) }}
          </p>
          <p v-if="preview.dates.length" class="BlockedPeriodsPanel__previewDates">
            {{ previewDatesLabel }}
          </p>
          <v-alert
            v-if="skippedBookings.length"
            type="warning"
            variant="tonal"
            density="compact"
            class="mt-2"
          >
            {{ $t('divercity.blockedPeriods.preview.skippedBookings', { dates: skippedBookings }) }}
          </v-alert>
          <v-alert
            v-if="skippedBlocked.length"
            type="info"
            variant="tonal"
            density="compact"
            class="mt-2"
          >
            {{ $t('divercity.blockedPeriods.preview.skippedBlocked', { dates: skippedBlocked }) }}
          </v-alert>
        </div>

        <v-alert v-if="formError" type="error" variant="tonal" density="compact">
          {{ formError }}
        </v-alert>

        <v-btn
          color="main-red"
          :loading="isSubmitting"
          :disabled="!preview || !preview.dates.length || isLoadingPreview"
          @click="submit"
        >
          {{
            preview && preview.dates.length > 1
              ? $t('divercity.blockedPeriods.submitMany', { count: preview.dates.length })
              : $t('divercity.blockedPeriods.submit')
          }}
        </v-btn>
      </div>
    </div>

    <v-divider class="my-6" />

    <div class="BlockedPeriodsPanel__listHeader">
      <p class="BlockedPeriodsPanel__listTitle" v-if="selectedDate">
        {{
          $t('divercity.blockedPeriods.filteredBy', { date: formatDate(toISODate(selectedDate)) })
        }}
      </p>
      <v-btn v-if="selectedDate" variant="text" size="small" @click="clearDateFilter">
        {{ $t('divercity.blockedPeriods.clearFilter') }}
      </v-btn>
    </div>

    <ul class="BlockedPeriodsPanel__list">
      <li
        v-for="period in filteredBlockedPeriods"
        :key="period.id"
        class="BlockedPeriodsPanel__listItem"
      >
        <span class="BlockedPeriodsPanel__listDate">{{ formatDate(period.date) }}</span>
        <span>{{ period.startTime }} - {{ period.endTime }}</span>
        <span v-if="period.reason" class="BlockedPeriodsPanel__listReason">{{
          period.reason
        }}</span>
        <span v-if="period.recurrenceGroupId" class="BlockedPeriodsPanel__seriesTag">
          {{ $t('divercity.blockedPeriods.recurrence.seriesTag') }}
        </span>
        <v-btn
          variant="text"
          density="comfortable"
          size="small"
          :loading="deletingId === period.id"
          @click="unblock(period.id)"
        >
          {{ $t('divercity.blockedPeriods.recurrence.unblockThisOne') }}
        </v-btn>
        <v-btn
          v-if="period.recurrenceGroupId"
          variant="text"
          density="comfortable"
          size="small"
          color="main-red"
          :loading="unblockingSeriesId === period.recurrenceGroupId"
          @click="unblockWholeSeries(period.recurrenceGroupId)"
        >
          {{ $t('divercity.blockedPeriods.recurrence.unblockWholeSeries') }}
        </v-btn>
      </li>
      <li v-if="!filteredBlockedPeriods.length" class="BlockedPeriodsPanel__empty">
        {{ $t('divercity.blockedPeriods.empty') }}
      </li>
    </ul>
  </div>
</template>

<script setup lang="ts">
import { useSpacesStore } from '@/stores/divercity/spacesStore'
import { useBlockedPeriodsStore } from '@/stores/divercity/blockedPeriodsStore'
import { NotificationType } from '@/models/enums/app/NotificationType'
import { addNotification } from '@/services/notifications/NotificationService'
import { i18n } from '@/plugins/i18n'
import type { BlockedPeriodBatchResult } from '@/models/interfaces/divercity/BlockedPeriod'
import { SpacesService } from '@/services/divercity/SpacesService'
import { computed, onMounted, ref, watch } from 'vue'
import { DatePicker as VCDatePicker } from 'v-calendar'
import 'v-calendar/style.css'
import { getHalfHourTimeOptions } from '@/services/utils/divercity/timeSlots'

/** Jours de la semaine, numérotés comme côté API (1 = lundi ... 7 = dimanche). */
const WEEKDAYS = [
  { value: 1, label: 'Lun' },
  { value: 2, label: 'Mar' },
  { value: 3, label: 'Mer' },
  { value: 4, label: 'Jeu' },
  { value: 5, label: 'Ven' },
  { value: 6, label: 'Sam' },
  { value: 7, label: 'Dim' }
]
/** « Toute la journée » : horaires d'ouverture du tiers-lieu. */
const OPENING_TIME = '08:30'
const CLOSING_TIME = '17:30'
const PREVIEW_MAX_DATES = 12

const spacesStore = useSpacesStore()
const blockedPeriodsStore = useBlockedPeriodsStore()
const space = computed(() => spacesStore.mainSpace)

const selectedDate = ref<Date | null>(null)
// Le calendrier suit la date de début saisie, pour voir l'aperçu en pointillés.
const calendarRef = ref<{ move: (date: Date) => Promise<boolean> } | null>(null)
const todayIso = toISODate(new Date())

function emptyForm() {
  return {
    startDate: '',
    endDate: '',
    weekdays: [1, 2, 3, 4, 5, 6, 7],
    allDay: false,
    startTime: '',
    endTime: '',
    reason: ''
  }
}

const form = ref(emptyForm())
watch(
  () => form.value.startDate,
  (startDate) => {
    if (startDate) calendarRef.value?.move(new Date(`${startDate}T00:00:00`))
  }
)
const formError = ref('')
const isSubmitting = ref(false)
const deletingId = ref<string | null>(null)
const unblockingSeriesId = ref<string | null>(null)
const preview = ref<BlockedPeriodBatchResult | null>(null)
const isLoadingPreview = ref(false)

const timeOptions = getHalfHourTimeOptions()

const isRange = computed(
  () => !!form.value.startDate && !!form.value.endDate && form.value.endDate > form.value.startDate
)
const startTime = computed(() => (form.value.allDay ? OPENING_TIME : form.value.startTime))
const endTime = computed(() => (form.value.allDay ? CLOSING_TIME : form.value.endTime))

function toggleWeekday(day: number) {
  form.value.weekdays = form.value.weekdays.includes(day)
    ? form.value.weekdays.filter((d) => d !== day)
    : [...form.value.weekdays, day].sort()
}

/** Corps commun à l'aperçu et à l'enregistrement. */
function batchPayload() {
  return {
    space: `/api/spaces/${space.value!.id}`,
    startDate: form.value.startDate,
    endDate: isRange.value ? form.value.endDate : form.value.startDate,
    weekdays: isRange.value ? form.value.weekdays : [],
    startTime: startTime.value,
    endTime: endTime.value,
    ...(form.value.reason ? { reason: form.value.reason } : {})
  }
}

/** Message d'erreur de saisie, ou null si l'aperçu peut être calculé. */
function validationError(): string | null {
  if (!form.value.startDate || !startTime.value || !endTime.value) return null
  if (startTime.value >= endTime.value)
    return i18n.t('divercity.blockedPeriods.errors.invalidRange')
  if (isRange.value && !form.value.weekdays.length) {
    return i18n.t('divercity.blockedPeriods.errors.noWeekday')
  }
  return null
}

let previewTimer: ReturnType<typeof setTimeout> | undefined
let previewRequestId = 0

watch(
  () => [
    form.value.startDate,
    form.value.endDate,
    form.value.weekdays,
    startTime.value,
    endTime.value
  ],
  () => {
    clearTimeout(previewTimer)
    formError.value = validationError() ?? ''
    if (
      !space.value ||
      !form.value.startDate ||
      !startTime.value ||
      !endTime.value ||
      formError.value
    ) {
      preview.value = null
      return
    }
    previewTimer = setTimeout(loadPreview, 300)
  },
  { deep: true }
)

async function loadPreview() {
  const requestId = ++previewRequestId
  isLoadingPreview.value = true
  try {
    const result = await SpacesService.postBlockedPeriodsBatch({ ...batchPayload(), dryRun: true })
    if (requestId === previewRequestId) preview.value = result
  } catch (error) {
    if (requestId === previewRequestId) {
      preview.value = null
      formError.value = apiErrorMessage(error)
    }
  } finally {
    if (requestId === previewRequestId) isLoadingPreview.value = false
  }
}

function apiErrorMessage(error: unknown): string {
  const detail = (error as { response?: { data?: { detail?: string } } })?.response?.data?.detail
  return detail || i18n.t('divercity.blockedPeriods.submitError')
}

function formatShortDate(iso: string): string {
  return new Date(`${iso}T00:00:00`).toLocaleDateString('fr-FR', {
    weekday: 'short',
    day: 'numeric',
    month: 'short'
  })
}

const previewDatesLabel = computed(() => {
  const dates = preview.value?.dates ?? []
  const shown = dates.slice(0, PREVIEW_MAX_DATES).map(formatShortDate).join(', ')
  return dates.length > PREVIEW_MAX_DATES
    ? `${shown} ${i18n.t('divercity.blockedPeriods.preview.more', { count: dates.length - PREVIEW_MAX_DATES })}`
    : shown
})

const skippedBookings = computed(() =>
  (preview.value?.skipped ?? [])
    .filter((s) => s.reason === 'booking')
    .map((s) => formatShortDate(s.date))
    .join(', ')
)
const skippedBlocked = computed(() =>
  (preview.value?.skipped ?? [])
    .filter((s) => s.reason === 'already_blocked')
    .map((s) => formatShortDate(s.date))
    .join(', ')
)

onMounted(async () => {
  if (space.value) {
    await blockedPeriodsStore.getBlockedPeriods(space.value.id)
  }
})

const sortedBlockedPeriods = computed(() =>
  [...blockedPeriodsStore.blockedPeriods].sort((a, b) =>
    a.date === b.date ? a.startTime.localeCompare(b.startTime) : a.date.localeCompare(b.date)
  )
)

const calendarAttributes = computed(() => [
  ...blockedPeriodsStore.blockedPeriods.map((period) => ({
    key: period.id,
    dates: new Date(`${period.date.split('T')[0]}T00:00:00`),
    highlight: {
      style: {
        backgroundColor: 'rgba(249, 115, 22, 0.7)',
        borderRadius: '50%'
      },
      contentStyle: {
        color: '#ffffff',
        fontWeight: '600'
      }
    }
  })),
  // Aperçu : dates qui seront bloquées (cercle pointillé)
  ...(preview.value?.dates ?? []).map((date) => ({
    key: `preview-${date}`,
    dates: new Date(`${date}T00:00:00`),
    highlight: {
      style: {
        backgroundColor: 'transparent',
        border: '2px dashed #f97316',
        borderRadius: '50%'
      },
      contentStyle: { color: '#f97316', fontWeight: '700' }
    }
  }))
])

function formatDate(date: string): string {
  return new Date(`${date.split('T')[0]}T00:00:00`).toLocaleDateString('fr-FR', {
    weekday: 'short',
    day: 'numeric',
    month: 'long'
  })
}

function toISODate(date: Date): string {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const filteredBlockedPeriods = computed(() => {
  if (!selectedDate.value) return sortedBlockedPeriods.value
  const iso = toISODate(selectedDate.value)
  return sortedBlockedPeriods.value.filter((period) => period.date.split('T')[0] === iso)
})

function clearDateFilter() {
  selectedDate.value = null
}

async function unblock(id: string) {
  deletingId.value = id
  try {
    await blockedPeriodsStore.unblockBlockedPeriod(id)
    addNotification(i18n.t('divercity.blockedPeriods.unblockSuccess'), NotificationType.SUCCESS)
  } catch (error) {
    addNotification(
      i18n.t('divercity.blockedPeriods.unblockError'),
      NotificationType.ERROR,
      error as string
    )
  }
  deletingId.value = null
}

async function unblockWholeSeries(recurrenceGroupId: string) {
  unblockingSeriesId.value = recurrenceGroupId
  try {
    await blockedPeriodsStore.unblockSeries(recurrenceGroupId)
    addNotification(
      i18n.t('divercity.blockedPeriods.unblockSeriesSuccess'),
      NotificationType.SUCCESS
    )
  } catch (error) {
    addNotification(
      i18n.t('divercity.blockedPeriods.unblockSeriesError'),
      NotificationType.ERROR,
      error as string
    )
  }
  unblockingSeriesId.value = null
}

async function submit() {
  formError.value = ''
  if (!space.value) return
  if (!form.value.startDate || !startTime.value || !endTime.value) {
    formError.value = i18n.t('divercity.blockedPeriods.errors.missingFields')
    return
  }
  const error = validationError()
  if (error) {
    formError.value = error
    return
  }

  isSubmitting.value = true
  try {
    const result = await SpacesService.postBlockedPeriodsBatch(batchPayload())
    await blockedPeriodsStore.getBlockedPeriods(space.value.id)
    form.value = emptyForm()
    preview.value = null
    addNotification(
      i18n.t('divercity.blockedPeriods.submitSuccessMany', result.created),
      NotificationType.SUCCESS
    )
  } catch (err) {
    formError.value = apiErrorMessage(err)
    addNotification(
      i18n.t('divercity.blockedPeriods.submitError'),
      NotificationType.ERROR,
      err as string
    )
  }
  isSubmitting.value = false
}
</script>

<style lang="scss" scoped>
.BlockedPeriodsPanel {
  padding: 2rem;
  background: white;

  &__title {
    font-size: $font-size-h3;
    margin-bottom: 1.5rem;
  }
  &__layout {
    display: grid;
    grid-template-columns: minmax(18rem, 22rem) 1fr;
    gap: 2rem;
    align-items: start;
  }

  &__form {
    display: flex;
    flex-flow: column nowrap;
    gap: 1.25rem;
    position: relative;
    z-index: 1;

    /* Alignement et placement propre de l'icône calendrier native Vuetify/HTML */
    :deep(input[type='date']) {
      position: relative;

      &::-webkit-calendar-picker-indicator {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        cursor: pointer;
      }
    }
  }

  &__calendarCtn {
    position: relative;
    z-index: 0;
    --vc-accent-600: #f97316;
    --vc-font-family: inherit;
    width: 100%;
  }

  &__timeRow {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;

    > * {
      flex: 1 1 12rem;
      min-width: 0;
    }
  }

  &__hint {
    font-size: $font-size-xs;
    color: rgb(var(--v-theme-main-grey-dark));
    margin: -0.75rem 0 0;
  }

  &__calendarCtn &__hint {
    margin-top: 0.5rem;
  }

  &__weekdays {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
  }

  &__weekdayChips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
  }

  &__presets {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
  }

  &__preview {
    padding: 0.75rem 1rem;
    border: 1px dashed #f97316;
    border-radius: $dim-radius;
    background: rgba(249, 115, 22, 0.05);
  }

  &__previewCount {
    font-weight: 700;
    margin: 0;
  }

  &__previewDates {
    font-size: $font-size-sm;
    margin: 0.25rem 0 0;
  }

  &__listHeader {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 1rem;
  }

  &__listTitle {
    font-weight: 700;
    font-size: $font-size-sm;
  }

  &__list {
    display: flex;
    flex-flow: column nowrap;
    gap: 0.5rem;
    padding: 0;
    list-style: none;
  }

  &__listItem {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 0.5rem 0.75rem;
    border-left: 3px solid #f97316;
    background: rgba(249, 115, 22, 0.08);
    flex-wrap: wrap;
    border-radius: 0 $dim-radius $dim-radius 0;
  }

  &__listDate {
    font-weight: 700;
    min-width: 9rem;
  }
  &__listReason {
    color: rgb(var(--v-theme-main-grey-dark));
    flex: 1;
  }

  &__seriesTag {
    font-size: $font-size-xs;
    font-weight: 700;
    color: #f97316;
    background: rgba(249, 115, 22, 0.15);
    border-radius: 1rem;
    padding: 0.15rem 0.6rem;
  }

  &__empty {
    color: rgb(var(--v-theme-main-grey));
    font-size: $font-size-sm;
  }
}

@media (max-width: $bp-xl) {
  .BlockedPeriodsPanel__layout {
    grid-template-columns: 1fr;
  }
}
</style>
