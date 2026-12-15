<template>
  <div class="AdminPanel">
    <AdminTopBar
      page="Bookings"
      :items="bookingsStore.bookings"
      :sortingListItems="[
        { sortingKey: 'EN_ATTENTE', text: $t('divercity.admin.sortPending') },
        { sortingKey: 'EN_COURS_DE_TRAITEMENT', text: $t('divercity.admin.sortInProgress') },
        { sortingKey: 'ACCEPTEE', text: $t('divercity.admin.sortAccepted') },
        { sortingKey: 'REFUSEE', text: $t('divercity.admin.sortRefused') },
        { sortingKey: 'ANNULEE', text: $t('divercity.admin.sortCancelled') },
        { sortingKey: 'submittedAt', text: $t('divercity.admin.sortSubmittedAt') },
        { sortingKey: 'eventDate', text: $t('divercity.admin.sortEventDate') }
      ]"
      searchKey="title"
      @updateSortingKey="handleSortingKeyChange"
      @update-search-query="searchQuery = $event"
    >
      <template #right-buttons>
        <BookingCalendarFilter v-model="calendarDateFilter" :occupancy="occupancyByDate" />
      </template>
    </AdminTopBar>
    <AdminTable
      :items="filteredItems"
      :table-keys="['title', 'period', 'timeRange', 'submittedAt', 'statusDisplay']"
      :headers="tableHeaders"
      :date-keys="['submittedAt']"
      :column-widths="['26%', '19%', '15%', '20%', '20%']"
      :chip-keys="['statusDisplay']"
      :chip-color-fn="(item: any) => item.statusColor"
      :tooltip-fn="bookingTooltip"
      row-clickable
      selectable
      @row-click="openDetail"
    />
    <BookingDetailDialog
      :show="showDetail"
      :booking="selectedBooking"
      @close="closeDetail"
      @updated="handleUpdated"
    />
  </div>
</template>

<script setup lang="ts">
import AdminTable from '@/components/admin/AdminTable.vue'
import AdminTopBar from '@/components/admin/AdminTopBar.vue'
import {
  formatBookingHoursShort,
  formatBookingPeriod,
  formatBookingPeriodShort,
  formatBookingSlotLines,
  getBookingSlots
} from '@/services/utils/divercity/bookingPeriod'
import BookingCalendarFilter from './BookingCalendarFilter.vue'
import type { Booking } from '@/models/interfaces/divercity/Booking'
import { useBookingsStore } from '@/stores/divercity/bookingsStore'
import { SpacesService } from '@/services/divercity/SpacesService'
import { addNotification } from '@/services/notifications/NotificationService'
import { NotificationType } from '@/models/enums/app/NotificationType'
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { i18n } from '@/plugins/i18n'
import BookingDetailDialog from './BookingDetailDialog.vue'
import { getBookingStatusColor } from '@/services/divercity/BookingStatusService'

const bookingsStore = useBookingsStore()
const sortingKey = ref('EN_ATTENTE')
const searchQuery = ref('')
const calendarDateFilter = ref<string | null>(null)
const showDetail = ref(false)
const selectedBooking = ref<Booking | null>(null)

// Par défaut : plus ancienne d'abord
const submittedAtSortDirection = ref<'asc' | 'desc'>('asc')
const eventDateSortDirection = ref<'asc' | 'desc'>('asc')

const STATUS_SORT_KEYS = ['EN_ATTENTE', 'EN_COURS_DE_TRAITEMENT', 'ACCEPTEE', 'REFUSEE', 'ANNULEE']

const WORK_DAY_MINUTES = 540

// En-têtes avec flèche indiquant le sens du tri sur "Date de soumission"
const tableHeaders = computed(() => {
  const base = [
    i18n.t('divercity.admin.headers.title'),
    i18n.t('divercity.admin.headers.date'),
    i18n.t('divercity.admin.headers.time'),
    i18n.t('divercity.admin.headers.submittedAt'),
    i18n.t('divercity.admin.headers.status')
  ]

  if (sortingKey.value === 'submittedAt') {
    const arrow = submittedAtSortDirection.value === 'asc' ? '↑' : '↓'
    base[3] = `${arrow} ${base[3]}`
  }

  if (sortingKey.value === 'eventDate') {
    const arrow = eventDateSortDirection.value === 'asc' ? '↑' : '↓'
    base[1] = `${arrow} ${base[1]}`
  }

  return base
})

function handleSortingKeyChange(newKey: string) {
  if (newKey === 'submittedAt') {
    submittedAtSortDirection.value =
      sortingKey.value === 'submittedAt'
        ? submittedAtSortDirection.value === 'asc'
          ? 'desc'
          : 'asc'
        : 'asc'
  }

  if (newKey === 'eventDate') {
    eventDateSortDirection.value =
      sortingKey.value === 'eventDate'
        ? eventDateSortDirection.value === 'asc'
          ? 'desc'
          : 'asc'
        : 'asc'
  }

  sortingKey.value = newKey
}

async function refresh() {
  await bookingsStore.getManagedBookings()
}

function openDetail(item: Booking) {
  selectedBooking.value = item
  showDetail.value = true
}

function closeDetail() {
  showDetail.value = false
  if (route.query.booking) {
    router.replace({ query: { ...route.query, booking: undefined } })
  }
}

async function handleUpdated() {
  await refresh()
  closeDetail()
}

/**
 * Lien direct depuis les e-mails du workflow : /admin/reservations?booking={id}
 * ouvre la fiche de la réservation concernée.
 */
const route = useRoute()
const router = useRouter()
const openedFromLink = ref<string | null>(null)

async function openFromLink(bookingId: string) {
  if (openedFromLink.value === bookingId) return
  openedFromLink.value = bookingId
  const fromList = bookingsStore.bookings.find((b) => b.id === bookingId)
  if (fromList) {
    openDetail(fromList)
    return
  }
  try {
    openDetail(await SpacesService.getBooking(bookingId))
  } catch {
    addNotification(i18n.t('divercity.admin.workflow.notFound'), NotificationType.ERROR)
  }
}

watch(
  [() => route.query.booking, () => bookingsStore.bookings.length],
  ([bookingId]) => {
    if (typeof bookingId === 'string' && bookingId) {
      openFromLink(bookingId)
    } else {
      openedFromLink.value = null
    }
  },
  { immediate: true }
)

function timeToMinutes(time: string): number {
  const [hours, minutes] = time.split(':').map(Number)
  return hours * 60 + minutes
}

const occupancyByDate = computed(() => {
  const totalsByDate: Record<string, number> = {}

  // Une réservation sur plusieurs jours occupe chacun de ses jours.
  for (const booking of bookingsStore.bookings) {
    for (const slot of getBookingSlots(booking)) {
      if (!slot.startTime || !slot.endTime) continue
      const duration = timeToMinutes(slot.endTime) - timeToMinutes(slot.startTime)
      totalsByDate[slot.date] = (totalsByDate[slot.date] || 0) + Math.max(duration, 0)
    }
  }

  const result: Record<string, 'partial' | 'full'> = {}
  for (const [date, minutes] of Object.entries(totalsByDate)) {
    result[date] = minutes >= WORK_DAY_MINUTES ? 'full' : 'partial'
  }
  return result
})

const sortedBookings = computed(() => {
  const list = [...bookingsStore.bookings]

  if (STATUS_SORT_KEYS.includes(sortingKey.value)) {
    return list.sort((a, b) => {
      const aMatch = (a.status as any)?.code === sortingKey.value ? 0 : 1
      const bMatch = (b.status as any)?.code === sortingKey.value ? 0 : 1
      return aMatch - bMatch
    })
  }

  if (sortingKey.value === 'submittedAt') {
    return list.sort((a, b) => {
      const cmp = (a.submittedAt ?? '').localeCompare(b.submittedAt ?? '')
      return submittedAtSortDirection.value === 'asc' ? cmp : -cmp
    })
  }

  // eventDate (et cas par défaut)
  return list.sort((a, b) => {
    const cmp = a.date.localeCompare(b.date)
    return eventDateSortDirection.value === 'asc' ? cmp : -cmp
  })
})

const searchFilteredBookings = computed(() => {
  if (!searchQuery.value) return sortedBookings.value
  return sortedBookings.value.filter((b) =>
    b.title.toLowerCase().includes(searchQuery.value.toLowerCase())
  )
})

const calendarFilteredBookings = computed(() => {
  if (!calendarDateFilter.value) return searchFilteredBookings.value
  // Une réservation correspond si l'un de ses jours est la date filtrée.
  return searchFilteredBookings.value.filter((b) =>
    getBookingSlots(b).some((slot) => slot.date === calendarDateFilter.value)
  )
})

/**
 * Infobulle des colonnes Date et Horaire : la période complète (« Du 23 décembre
 * au 25 décembre 2026 ») puis le détail jour par jour avec les horaires.
 */
function bookingTooltip(item: any, tableKey: string): string | undefined {
  if (tableKey === 'statusDisplay') {
    if (!item.workflowStep || !item.workflowDeadline) return undefined
    const deadline = new Date(item.workflowDeadline).toLocaleString('fr-FR', {
      dateStyle: 'short',
      timeStyle: 'short'
    })
    return item.workflowOverdue
      ? `${i18n.t('divercity.admin.workflow.overdue')} · ${deadline}`
      : i18n.t('divercity.admin.workflow.deadline', { date: deadline })
  }
  if (tableKey !== 'period' && tableKey !== 'timeRange') return undefined
  const period = formatBookingPeriod(item)
  const title = period.charAt(0).toUpperCase() + period.slice(1)
  return `${title}\n${formatBookingSlotLines(item)}`
}

/**
 * Statut affiché dans le tableau : l'étape du circuit de validation pour une
 * demande en cours (« À examiner », « En attente de la Direction »,
 * « Décision à notifier »), en rouge si son délai est dépassé.
 */
function statusDisplay(b: Booking): string {
  if (b.workflowStep) return i18n.t(`divercity.admin.workflow.steps.${b.workflowStep}`)
  return (b.status as { label?: string } | undefined)?.label ?? ''
}

function statusColor(b: Booking): string {
  if (b.workflowStep && b.workflowOverdue) return 'main-red'
  if (b.workflowStep === 'VISITOR_NOTIFICATION') return 'main-blue'
  return getBookingStatusColor((b.status as { code?: string } | undefined)?.code)
}

const filteredItems = computed(() =>
  calendarFilteredBookings.value.map((b) => ({
    ...b,
    period: formatBookingPeriodShort(b),
    timeRange: formatBookingHoursShort(b),
    statusDisplay: statusDisplay(b),
    statusColor: statusColor(b)
  }))
)
</script>
