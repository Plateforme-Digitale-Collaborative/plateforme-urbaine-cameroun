<template>
  <div class="BookingDecisionActions">
    <!-- 1. Examen par l'Office Manager (ou la Coordo) -->
    <template v-if="step === 'OFFICE_REVIEW'">
      <v-btn
        size="small"
        color="main-green"
        variant="tonal"
        :loading="isSubmitting"
        @click="showForwardConfirm = true"
      >
        {{ $t('divercity.admin.workflow.forward') }}
      </v-btn>
      <v-btn size="small" color="main-red" variant="tonal" @click="openRefuse('office')">
        {{ $t('divercity.admin.workflow.refuseIneligible') }}
      </v-btn>
    </template>

    <!-- 2. Décision de la Direction -->
    <template v-else-if="step === 'DIRECTION_DECISION'">
      <v-btn
        size="small"
        color="main-green"
        variant="tonal"
        :loading="isSubmitting"
        @click="directionAccept"
      >
        {{ $t('divercity.admin.workflow.accept') }}
      </v-btn>
      <v-btn size="small" color="main-red" variant="tonal" @click="openRefuse('direction')">
        {{ $t('divercity.admin.workflow.refuse') }}
      </v-btn>
    </template>

    <!-- 3. Notification du visiteur par l'Office Manager (ou la Coordo) -->
    <template v-else-if="step === 'VISITOR_NOTIFICATION'">
      <v-btn
        size="small"
        color="main-blue"
        variant="flat"
        :loading="isSubmitting"
        @click="showNotifyConfirm = true"
      >
        {{ $t('divercity.admin.workflow.notifyVisitor') }}
      </v-btn>
    </template>

    <template v-else-if="statusCode === 'ACCEPTEE'">
      <v-btn size="small" color="main-red" variant="outlined" @click="showCancelDialog = true">
        {{ $t('divercity.admin.cancel') }}
      </v-btn>
    </template>

    <!-- Confirmation : transmission à la Direction -->
    <v-dialog v-model="showForwardConfirm" max-width="480">
      <v-card>
        <v-card-title>{{ $t('divercity.admin.workflow.forward') }}</v-card-title>
        <v-card-text>{{ $t('divercity.admin.workflow.forwardConfirm') }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="showForwardConfirm = false">{{ $t('forms.cancel') }}</v-btn>
          <v-btn color="main-green" :loading="isSubmitting" @click="forward">{{
            $t('divercity.admin.workflow.forward')
          }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Confirmation : notification du visiteur -->
    <v-dialog v-model="showNotifyConfirm" max-width="480">
      <v-card>
        <v-card-title>{{ $t('divercity.admin.workflow.notifyVisitor') }}</v-card-title>
        <v-card-text>
          {{ $t('divercity.admin.workflow.notifyConfirm', { decision: decisionLabel }) }}
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="showNotifyConfirm = false">{{ $t('forms.cancel') }}</v-btn>
          <v-btn color="main-blue" :loading="isSubmitting" @click="notifyVisitor">{{
            $t('divercity.admin.workflow.notifyVisitor')
          }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Refus (Office Manager : non éligible / Direction), motif obligatoire -->
    <v-dialog v-model="showRefuseDialog" max-width="480">
      <v-card>
        <v-card-title>{{
          refuseContext === 'office'
            ? $t('divercity.admin.workflow.refuseIneligibleTitle')
            : $t('divercity.admin.workflow.refuseDirectionTitle')
        }}</v-card-title>
        <v-card-text>
          <p class="BookingDecisionActions__hint">
            {{
              refuseContext === 'office'
                ? $t('divercity.admin.workflow.refuseIneligibleHint')
                : $t('divercity.admin.workflow.refuseDirectionHint')
            }}
          </p>
          <v-textarea
            variant="outlined"
            v-model="refusalReason"
            :label="$t('divercity.admin.refusalReason')"
            :hint="$t('divercity.admin.workflow.refuseHint')"
            persistent-hint
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="showRefuseDialog = false">{{ $t('forms.cancel') }}</v-btn>
          <v-btn
            color="main-red"
            :loading="isSubmitting"
            :disabled="!refusalReason.trim()"
            @click="refuse"
            >{{ $t('divercity.admin.workflow.refuse') }}</v-btn
          >
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog v-model="showCancelDialog" max-width="480">
      <v-card>
        <v-card-title>{{ $t('divercity.admin.cancelDialogTitle') }}</v-card-title>
        <v-card-text>
          <v-textarea
            variant="outlined"
            v-model="cancellationReason"
            :label="$t('divercity.admin.cancellationReason')"
          />
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="showCancelDialog = false">{{ $t('forms.cancel') }}</v-btn>
          <v-btn color="main-red" :loading="isSubmitting" @click="cancel">{{
            $t('forms.save')
          }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup lang="ts">
import type { Booking } from '@/models/interfaces/divercity/Booking'
import { SpacesService } from '@/services/divercity/SpacesService'
import { addNotification } from '@/services/notifications/NotificationService'
import { NotificationType } from '@/models/enums/app/NotificationType'
import { i18n } from '@/plugins/i18n'
import { computed, ref } from 'vue'

const props = defineProps<{ booking: Booking }>()
const emit = defineEmits(['updated'])

const statusCode = computed(() => (props.booking.status as { code?: string } | undefined)?.code)
const step = computed(() => props.booking.workflowStep ?? null)
const decisionLabel = computed(() =>
  props.booking.directionDecision === 'ACCEPTEE'
    ? i18n.t('divercity.admin.workflow.decisionAccepted')
    : i18n.t('divercity.admin.workflow.decisionRefused')
)

const showForwardConfirm = ref(false)
const showNotifyConfirm = ref(false)
const showRefuseDialog = ref(false)
const showCancelDialog = ref(false)
const refuseContext = ref<'office' | 'direction'>('office')
const refusalReason = ref('')
const cancellationReason = ref('')
const isSubmitting = ref(false)

function openRefuse(context: 'office' | 'direction') {
  refuseContext.value = context
  refusalReason.value = ''
  showRefuseDialog.value = true
}

/**
 * Exécute une action du workflow : notification de succès, fermeture des
 * dialogues et rechargement de la liste ; en cas d'erreur, le message de
 * l'API (conflit, étape déjà traitée...) est affiché.
 */
async function run(action: () => Promise<unknown>, successKey: string) {
  isSubmitting.value = true
  try {
    await action()
    addNotification(i18n.t(successKey), NotificationType.SUCCESS)
    showForwardConfirm.value = false
    showNotifyConfirm.value = false
    showRefuseDialog.value = false
    showCancelDialog.value = false
    emit('updated')
  } catch (error) {
    addNotification(
      i18n.t('divercity.admin.decisionError'),
      NotificationType.ERROR,
      error as string
    )
  }
  isSubmitting.value = false
}

function forward() {
  return run(
    () => SpacesService.patchBookingOfficeReview(props.booking.id, 'forward'),
    'divercity.admin.workflow.forwardSuccess'
  )
}

function directionAccept() {
  return run(
    () => SpacesService.patchBookingDirectionDecision(props.booking.id, 'accept'),
    'divercity.admin.workflow.directionSuccess'
  )
}

function refuse() {
  const reason = refusalReason.value.trim()
  if (!reason) return
  return refuseContext.value === 'office'
    ? run(
        () => SpacesService.patchBookingOfficeReview(props.booking.id, 'refuse', reason),
        'divercity.admin.workflow.refuseSuccess'
      )
    : run(
        () => SpacesService.patchBookingDirectionDecision(props.booking.id, 'refuse', reason),
        'divercity.admin.workflow.directionSuccess'
      )
}

function notifyVisitor() {
  return run(
    () => SpacesService.patchBookingNotifyVisitor(props.booking.id),
    'divercity.admin.workflow.notifySuccess'
  )
}

function cancel() {
  return run(
    () => SpacesService.patchBookingCancellation(props.booking.id, cancellationReason.value),
    'divercity.admin.cancelSuccess'
  )
}
</script>

<style lang="scss" scoped>
.BookingDecisionActions {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  min-width: 0;

  :deep(.v-btn) {
    flex-shrink: 0; // le bouton garde sa taille naturelle, jamais tronqué
  }

  &__hint {
    font-size: $font-size-sm;
    margin-bottom: 0.75rem;
  }
}
</style>
