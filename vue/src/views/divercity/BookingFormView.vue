<template>
  <div class="BookingFormView" v-if="space" ref="formRoot">
    <div class="BookingFormView__header" v-if="!isDone">
      <PageTitle
        :title="isEditMode ? $t('divercity.booking.editTitle') : $t('divercity.booking.title')"
      />
    </div>

    <div class="BookingFormView__topActions">
      <v-btn
        v-if="!isDone && currentStep > 1"
        variant="outlined"
        color="main-blue"
        @click="goPrevious"
      >
        {{ $t('divercity.form.previous') }}
      </v-btn>
      <v-btn
        variant="elevated"
        color="main-red"
        class="ms-auto"
        v-if="!isDone"
        @click="handleCancelClick"
      >
        {{ $t('divercity.form.cancel') }}
      </v-btn>
    </div>

    <!-- Réservation simplifiée : case réservée aux administrateurs de l'espace.
         Cochée, les champs facultatifs (rôle, contact, ordre du jour,
         documents ressources) sont masqués. -->
    <div v-if="!isDone && canChooseSimplified" class="BookingFormView__type">
      <v-switch
        :model-value="isSimplified"
        color="main-blue"
        inset
        hide-details
        density="compact"
        :label="$t('divercity.booking.type.simplified')"
        @update:model-value="(value: boolean | null) => setSimplified(!!value)"
      />
    </div>
    <v-alert
      v-else-if="!isDone && isEditMode && isSimplified"
      type="info"
      variant="tonal"
      density="compact"
      class="mb-4"
    >
      {{ $t('divercity.booking.type.editingSimplified') }}
    </v-alert>

    <v-stepper
      v-if="!isDone"
      v-model="currentStep"
      class="BookingFormView__stepper"
      flat
      non-linear
    >
      <v-stepper-header>
        <v-stepper-item
          :title="$t('divercity.booking.step1')"
          :value="1"
          :complete="currentStep > 1"
          :color="currentStep > 1 ? 'success' : 'main-blue'"
        />
        <v-divider />
        <v-stepper-item
          :title="$t('divercity.booking.step2')"
          :value="2"
          :complete="currentStep > 2"
          :color="currentStep > 2 ? 'success' : 'main-blue'"
        />
        <v-divider />
        <v-stepper-item
          :title="$t('divercity.booking.step3')"
          :value="3"
          :color="currentStep > 3 ? 'success' : 'main-blue'"
        />
      </v-stepper-header>

      <v-form @submit.prevent>
        <v-stepper-window v-model="currentStep">
          <!-- Étape 1 : Identification du demandeur -->
          <v-stepper-window-item :value="1">
            <div class="Form Form--booking">
              <div class="Form__fieldCtn">
                <label class="Form__label required">{{
                  $t('divercity.booking.fields.lastName')
                }}</label>
                <v-text-field
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.lastName')"
                  v-model="form.lastName.value.value"
                  :error-messages="form.lastName.errorMessage.value"
                  @blur="form.lastName.handleChange"
                />
              </div>
              <div class="Form__fieldCtn">
                <label class="Form__label">{{ $t('divercity.booking.fields.firstName') }}</label>
                <v-text-field
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.firstName')"
                  v-model="form.firstName.value.value"
                  :error-messages="form.firstName.errorMessage.value"
                  @blur="form.firstName.handleChange"
                />
              </div>
              <div class="Form__fieldCtn">
                <label class="Form__label required">{{
                  $t('divercity.booking.fields.organization')
                }}</label>
                <v-text-field
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.organization')"
                  v-model="form.organization.value.value"
                  :error-messages="form.organization.errorMessage.value"
                  @blur="form.organization.handleChange"
                />
              </div>
              <div class="Form__fieldCtn" v-if="!isSimplified">
                <label class="Form__label required">{{
                  $t('divercity.booking.fields.role')
                }}</label>
                <v-text-field
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.role')"
                  v-model="form.role.value.value"
                  :error-messages="form.role.errorMessage.value"
                  @blur="form.role.handleChange"
                />
              </div>
              <div class="Form__fieldCtn">
                <label class="Form__label required">{{
                  $t('divercity.booking.fields.email')
                }}</label>
                <v-text-field
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.email')"
                  v-model="form.email.value.value"
                  :error-messages="form.email.errorMessage.value"
                  @blur="form.email.handleChange"
                />
              </div>
              <div class="Form__fieldCtn" v-if="!isSimplified">
                <label class="Form__label required">{{
                  $t('divercity.booking.fields.phone')
                }}</label>
                <v-text-field
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.phone')"
                  v-model="form.phone.value.value"
                  :error-messages="form.phone.errorMessage.value"
                  @blur="form.phone.handleChange"
                />
              </div>
            </div>
          </v-stepper-window-item>

          <!-- Étape 2 : Informations sur l'évènement / activité -->
          <v-stepper-window-item :value="2">
            <div class="Form Form--booking">
              <div class="Form__fieldCtn">
                <label class="Form__label required">{{
                  $t('divercity.booking.fields.title')
                }}</label>
                <v-text-field
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.title')"
                  v-model="form.title.value.value"
                  :error-messages="form.title.errorMessage.value"
                  @blur="form.title.handleChange"
                />
              </div>
              <div class="Form__fieldCtn">
                <label class="Form__label required">{{
                  $t('divercity.booking.fields.eventActivityType')
                }}</label>
                <v-select
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.eventActivityType')"
                  v-model="form.eventActivityType.value.value"
                  :items="eventActivityTypes"
                  item-title="label"
                  item-value="@id"
                  :error-messages="form.eventActivityType.errorMessage.value"
                  @blur="form.eventActivityType.handleChange(form.eventActivityType.value.value)"
                  clearable
                />
              </div>

              <div class="Form__fieldCtn">
                <label class="Form__label required">
                  {{ $t('divercity.booking.fields.participantCount') }}
                  <span v-if="space?.maxCapacity">
                    ({{
                      $t('divercity.booking.fields.maxCapacityHint', { max: space.maxCapacity })
                    }})</span
                  >
                </label>
                <v-text-field
                  type="number"
                  density="compact"
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.participantCount')"
                  v-model.number="form.participantCount.value.value"
                  :error-messages="form.participantCount.errorMessage.value"
                  @blur="form.participantCount.handleChange"
                />
                <v-alert
                  v-if="hasParticipantCountExceeded"
                  type="warning"
                  variant="tonal"
                  density="compact"
                  class="mt-2"
                >
                  {{
                    $t('divercity.booking.errors.participantCountExceeded', {
                      max: space.maxCapacity
                    })
                  }}
                </v-alert>
              </div>

              <!-- Pièces jointes existantes, affichées uniquement en mode édition -->
              <div class="Form__fieldCtn" v-if="!isSimplified && isEditMode && existingAgenda">
                <label class="Form__label">{{
                  $t('divercity.booking.fields.currentAgenda')
                }}</label>
                <a
                  :href="getAttachmentUrl(existingAgenda)"
                  target="_blank"
                  class="BookingFormView__existingFile"
                >
                  <v-icon icon="$folder" size="small" class="mr-1" />
                  {{ $t('divercity.admin.detail.agendaFile') }}
                </a>
              </div>
              <div class="Form__fieldCtn" v-if="!isSimplified">
                <label class="Form__label" :class="{ required: !isEditMode }">
                  {{
                    isEditMode
                      ? $t('divercity.booking.fields.replaceAgenda')
                      : $t('divercity.booking.fields.agenda')
                  }}
                </label>
                <v-file-input
                  density="compact"
                  variant="outlined"
                  accept=".pdf"
                  :placeholder="$t('divercity.booking.placeholders.agenda')"
                  v-model="form.agenda.value.value"
                  :error-messages="form.agenda.errorMessage.value"
                  @update:model-value="form.agenda.handleChange(form.agenda.value.value)"
                />
              </div>

              <div
                class="Form__fieldCtn"
                v-if="!isSimplified && isEditMode && existingResourceDocuments.length"
              >
                <label class="Form__label">{{
                  $t('divercity.booking.fields.currentResourceDocuments')
                }}</label>
                <div class="BookingFormView__attachedFiles">
                  <a
                    v-for="doc in existingResourceDocuments"
                    :key="doc.id"
                    :href="getAttachmentUrl(doc)"
                    target="_blank"
                    class="BookingFormView__existingFile mr-2 mb-2"
                  >
                    <v-icon icon="$folder" size="small" class="mr-1" />
                    {{ $t('divercity.admin.detail.resourceFile') }}
                  </a>
                </div>
              </div>
              <div class="Form__fieldCtn" v-if="!isSimplified">
                <label class="Form__label" :class="{ required: !isEditMode }">
                  {{
                    isEditMode
                      ? $t('divercity.booking.fields.replaceResourceDocument')
                      : $t('divercity.booking.fields.resourceDocument')
                  }}
                </label>
                <v-file-input
                  density="compact"
                  variant="outlined"
                  accept=".pdf"
                  multiple
                  persistent-placeholder
                  :placeholder="$t('divercity.booking.placeholders.resourceDocument')"
                  :hint="$t('divercity.booking.hints.resourceDocument')"
                  persistent-hint
                  v-model="form.resourceDocument.value.value"
                  :error-messages="form.resourceDocument.errorMessage.value"
                  @update:model-value="
                    form.resourceDocument.handleChange(form.resourceDocument.value.value)
                  "
                />
              </div>

              <div class="Form__fieldCtn">
                <label class="Form__label">{{
                  $t('divercity.booking.fields.additionalInformation')
                }}</label>
                <v-textarea
                  variant="outlined"
                  :placeholder="$t('divercity.booking.placeholders.additionalInformation')"
                  v-model="form.additionalInformation.value.value"
                  :error-messages="form.additionalInformation.errorMessage.value"
                  append-inner-icon="$paperclip"
                  @click:append-inner="triggerOtherDocumentInput"
                  @blur="form.additionalInformation.handleChange"
                />
                <input
                  ref="otherDocumentInput"
                  type="file"
                  multiple
                  accept=".pdf"
                  class="d-none"
                  @change="handleOtherDocumentChange"
                />
                <div class="BookingFormView__attachedFiles" v-if="otherDocumentFiles.length">
                  <v-chip
                    v-for="(file, index) in otherDocumentFiles"
                    :key="index"
                    closable
                    size="small"
                    class="mr-2 mb-2"
                    @click:close="removeOtherDocumentFile(index)"
                  >
                    {{ file.name }}
                  </v-chip>
                </div>
              </div>
            </div>
          </v-stepper-window-item>

          <!-- Étape 3 : Créneau souhaité (une ou plusieurs dates) -->
          <v-stepper-window-item :value="3">
            <div class="Form Form--booking">
              <BookingScheduleStep
                v-if="space"
                :space-id="space.id"
                :model-value="form.slots.value.value ?? []"
                :exclude-booking-id="editingBookingId"
                :show-errors="hasTriedScheduleStep"
                :skip-minimum-advance="isSimplified"
                @update:model-value="onSlotsChange"
                @update:has-conflict="(value: boolean) => (hasAvailabilityConflict = value)"
              />
              <span
                v-if="hasTriedScheduleStep && form.slots.errorMessage.value"
                class="text-error text-caption"
              >
                {{ form.slots.errorMessage.value }}
              </span>
            </div>
          </v-stepper-window-item>
        </v-stepper-window>
      </v-form>

      <div class="BookingFormView__actions">
        <v-btn v-if="currentStep > 1" variant="outlined" color="main-blue" @click="goPrevious">
          {{ $t('divercity.form.previous') }}
        </v-btn>
        <v-btn v-if="currentStep < 3" color="main-red" @click="goNext">
          {{ $t('divercity.form.next') }}
        </v-btn>
        <v-btn
          v-else
          color="main-red"
          :loading="isSubmitting"
          :disabled="hasAvailabilityConflict || hasParticipantCountExceeded"
          @click="onFinishClick"
        >
          {{ isEditMode ? $t('divercity.form.save') : $t('divercity.form.finish') }}
        </v-btn>
      </div>
    </v-stepper>

    <!-- Écran "Terminé" (uniquement pour une création) -->
    <div v-else class="BookingFormView__done">
      <h2>{{ $t('divercity.booking.done.title') }}</h2>
      <p class="BookingFormView__doneMessage">{{ $t('divercity.booking.done.message') }}</p>
      <v-alert type="info" variant="tonal" density="compact" class="BookingFormView__contactAlert">
        {{ $t('divercity.booking.done.contactHint', { email: space.email }) }}
      </v-alert>
      <div class="Form Form--booking">
        <label class="BookingFormView__informationSourceLabel">
          {{ $t('divercity.booking.done.informationSourceQuestion') }}
        </label>
        <v-radio-group
          v-model="sourceForm.informationSource.value.value"
          class="BookingFormView__informationSourceGroup"
        >
          <v-radio
            v-for="source in informationSources"
            :key="source['@id']"
            :label="source.label"
            :value="source['@id']"
          />
          <v-radio :label="$t('divercity.booking.done.other')" value="other" />
        </v-radio-group>

        <v-text-field
          v-if="sourceForm.informationSource.value.value === 'other'"
          density="compact"
          variant="outlined"
          :placeholder="$t('divercity.booking.done.otherPlaceholder')"
          v-model="otherSourceValue"
          class="mt-2"
        />
      </div>

      <v-btn color="main-red" :loading="isSourceSubmitting" @click="submitInformationSource">
        {{ $t('divercity.form.close') }}
      </v-btn>
    </div>

    <v-dialog v-model="showCancelConfirm" max-width="480">
      <v-card>
        <v-card-title>{{ $t('divercity.booking.cancelConfirm.title') }}</v-card-title>
        <v-card-text>{{ $t('divercity.booking.cancelConfirm.message') }}</v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="showCancelConfirm = false">
            {{ $t('divercity.booking.cancelConfirm.stay') }}
          </v-btn>
          <v-btn color="main-red" variant="elevated" @click="confirmCancel">
            {{ $t('divercity.booking.cancelConfirm.leave') }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup lang="ts">
import PageTitle from '@/components/text-elements/PageTitle.vue'
import type {
  Booking,
  BookingSlot,
  BookingSubmission,
  EventActivityType,
  InformationSource,
  BookingAttachment
} from '@/models/interfaces/divercity/Booking'
import { i18n } from '@/plugins/i18n'
import { addNotification } from '@/services/notifications/NotificationService'
import { NotificationType } from '@/models/enums/app/NotificationType'
import { BookingFormService } from '@/services/divercity/BookingFormService'
import { SpacesService } from '@/services/divercity/SpacesService'
import FileUploader from '@/services/files/FileUploader'
import { useApplicationStore } from '@/stores/applicationStore'
import { useSpacesStore } from '@/stores/divercity/spacesStore'
import { useUserStore } from '@/stores/userStore'
import { useRoute, useRouter } from 'vue-router'
import { computed, nextTick, onMounted, ref } from 'vue'
import { getBookingSlots } from '@/services/utils/divercity/bookingPeriod'
import BookingScheduleStep from './components/BookingScheduleStep.vue'

const applicationStore = useApplicationStore()
const spacesStore = useSpacesStore()
const userStore = useUserStore()
const router = useRouter()
const route = useRoute()

const space = computed(() => spacesStore.mainSpace)
const currentStep = ref(1)
const isDone = ref(false)
const createdBookingId = ref<string | null>(null)

// Mode édition : présence de ?edit={id} dans l'URL.
const editingBookingId = computed(() => (route.query.edit as string | undefined) ?? null)
const isEditMode = computed(() => !!editingBookingId.value)
const editingBooking = ref<Booking | null>(null)

const eventActivityTypes = ref<EventActivityType[]>([])
const informationSources = ref<InformationSource[]>([])
const showCancelConfirm = ref(false)
const otherSourceValue = ref('')
const formRoot = ref<HTMLElement | null>(null)

// Réservation simplifiée : proposée uniquement aux administrateurs (ROLE_ADMIN
// ou administrateur DiverCity), à la création. En modification, le type de la
// réservation est conservé tel quel.
const isSimplified = ref(false)
const canChooseSimplified = computed(
  () => !isEditMode.value && (userStore.userIsAdmin() || userStore.userIsDiverCitySpaceAdmin())
)

const { form, handleSubmit, isSubmitting, stepFields, setValues } =
  BookingFormService.getBookingForm(
    {
      lastName: userStore.currentUser?.lastName ?? '',
      firstName: userStore.currentUser?.firstName ?? '',
      email: userStore.currentUser?.email ?? '',
      organization: userStore.currentUser?.organisation ?? ''
    },
    isEditMode.value,
    isSimplified
  )

function setSimplified(value: boolean) {
  isSimplified.value = value
  if (value) {
    // Champs masqués en réservation simplifiée : on les vide pour ne rien
    // envoyer de saisi avant de cocher la case.
    form.role.value.value = ''
    form.phone.value.value = ''
    form.agenda.value.value = null
    form.resourceDocument.value.value = null
  }
}

const { form: sourceForm, isSubmitting: isSourceSubmitting } =
  BookingFormService.getInformationSourceForm()

const hasUnsavedChanges = computed(() => Object.values(form).some((field) => field.meta.dirty))

const otherDocumentInput = ref<HTMLInputElement | null>(null)
const otherDocumentFiles = ref<globalThis.File[]>([])

const existingAgenda = computed(
  () => editingBooking.value?.bookingAttachments?.find((a: any) => a.type === 'AGENDA') ?? null
)
const existingResourceDocuments = computed(
  () =>
    editingBooking.value?.bookingAttachments?.filter((a: any) => a.type === 'RESOURCE_DOCUMENT') ??
    []
)

function handleCancelClick() {
  if (hasUnsavedChanges.value) {
    showCancelConfirm.value = true
  } else {
    router.push({ name: isEditMode.value ? 'myDiverCityBookings' : 'divercitySpace' })
  }
}

function confirmCancel() {
  showCancelConfirm.value = false
  router.push({ name: isEditMode.value ? 'myDiverCityBookings' : 'divercitySpace' })
}

function triggerOtherDocumentInput() {
  otherDocumentInput.value?.click()
}

function handleOtherDocumentChange(event: Event) {
  const target = event.target as HTMLInputElement
  const newFiles = Array.from(target.files ?? [])
  otherDocumentFiles.value = [...otherDocumentFiles.value, ...newFiles]
  form.otherDocument.value.value = otherDocumentFiles.value as unknown as File[]
  form.otherDocument.handleChange(otherDocumentFiles.value as unknown as File[])
  target.value = ''
}

function removeOtherDocumentFile(index: number) {
  otherDocumentFiles.value.splice(index, 1)
  form.otherDocument.value.value = otherDocumentFiles.value as unknown as File[]
  form.otherDocument.handleChange(otherDocumentFiles.value as unknown as File[])
}

function getAttachmentUrl(attachment: BookingAttachment): string {
  const fileObject = attachment.fileObject
  return typeof fileObject === 'object' ? fileObject.contentUrl : ''
}

onMounted(async () => {
  const promises: Promise<any>[] = [
    SpacesService.getEventActivityTypes(),
    SpacesService.getInformationSources()
  ]

  if (isEditMode.value && editingBookingId.value) {
    promises.push(SpacesService.getBooking(editingBookingId.value))
  }

  const results = await Promise.all(promises)
  eventActivityTypes.value = results[0]
  informationSources.value = results[1]

  if (isEditMode.value && results[2]) {
    const booking = results[2] as Booking
    editingBooking.value = booking

    // Sécurité UX : si la réservation n'est plus EN_ATTENTE (modifiée entre
    // l'affichage de la liste et l'ouverture du formulaire), on bloque l'édition.
    if ((booking.status as any)?.code !== 'EN_ATTENTE') {
      addNotification(i18n.t('divercity.booking.errors.notEditable'), NotificationType.ERROR)
      router.push({ name: 'myDiverCityBookings' })
      return
    }

    isSimplified.value = !!booking.isSimplified

    setValues({
      lastName: booking.lastName,
      firstName: booking.firstName,
      organization: booking.organization ?? '',
      role: booking.role ?? '',
      email: booking.email,
      phone: booking.phone ?? '',
      title: booking.title,
      eventActivityType:
        booking.eventActivityType && typeof booking.eventActivityType === 'object'
          ? (booking.eventActivityType as any)['@id']
          : booking.eventActivityType,
      additionalInformation: booking.additionalInformation ?? '',
      participantCount: booking.participantCount,
      slots: getBookingSlots(booking)
    })
  } else if (spacesStore.preselectedSlot) {
    // Créneau choisi depuis la page de disponibilités : réservation d'un jour,
    // que le demandeur peut ensuite étendre à plusieurs jours.
    form.slots.value.value = [{ ...spacesStore.preselectedSlot }]
    spacesStore.preselectedSlot = null
  }

  applicationStore.isLoading = false
})

// Étape 3 : les erreurs de saisie ne s'affichent qu'après une première
// tentative de validation, pour ne pas agresser l'utilisateur pendant la saisie.
const hasTriedScheduleStep = ref(false)
const hasAvailabilityConflict = ref(false)

function onSlotsChange(slots: BookingSlot[]) {
  form.slots.value.value = slots
  if (hasTriedScheduleStep.value) {
    form.slots.validate()
  }
}

async function onFinishClick() {
  hasTriedScheduleStep.value = true
  const { valid } = await form.slots.validate()
  if (!valid) return
  if (isEditMode.value) {
    submitEdit()
  } else {
    submitBooking()
  }
}

async function goNext() {
  const fieldsToValidate = stepFields[currentStep.value]
  const results = await Promise.all(fieldsToValidate.map((key) => form[key].validate()))
  if (results.every((r) => r.valid)) {
    currentStep.value++
    await nextTick()
    formRoot.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

async function goPrevious() {
  currentStep.value--
  await nextTick()
  formRoot.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

const submitBooking = handleSubmit(
  async (values: any) => {
    try {
      const resourceFilesToUpload: File[] = values.resourceDocument ?? []
      const otherFilesToUpload: File[] = values.otherDocument ?? []

      // L'ordre du jour peut être absent pour une réservation simplifiée.
      const [agendaFile, resourceFiles, otherFiles] = await Promise.all([
        values.agenda ? FileUploader.uploadFile(values.agenda) : Promise.resolve(null),
        Promise.all(resourceFilesToUpload.map((f: File) => FileUploader.uploadFile(f))),
        Promise.all(otherFilesToUpload.map((f: File) => FileUploader.uploadFile(f)))
      ])

      const bookingAttachments: BookingSubmission['bookingAttachments'] = [
        ...(agendaFile
          ? [{ fileObject: agendaFile['@id'] as string, type: 'AGENDA' as const }]
          : []),
        ...resourceFiles.map((f) => ({ fileObject: f['@id'], type: 'RESOURCE_DOCUMENT' as const })),
        ...otherFiles.map((f) => ({ fileObject: f['@id'], type: 'OTHER' as const }))
      ]

      const booking = await SpacesService.postBooking({
        space: space.value!['@id'] as string,
        eventActivityType: values.eventActivityType || null,
        title: values.title,
        lastName: values.lastName,
        firstName: values.firstName,
        organization: values.organization,
        role: values.role || null,
        email: values.email,
        phone: values.phone || null,
        slots: values.slots,
        participantCount: values.participantCount,
        additionalInformation: values.additionalInformation,
        bookingAttachments,
        isSimplified: isSimplified.value
      })

      createdBookingId.value = (booking['@id'] as string).split('/').pop() ?? null
      isDone.value = true
    } catch (error) {
      addNotification(
        i18n.t('divercity.booking.errors.submit'),
        NotificationType.ERROR,
        error as string
      )
    }
  },
  (errors) => {
    console.error('Booking form submission errors:', errors)
    addNotification(i18n.t('forms.errors'), NotificationType.ERROR)
  }
)

// Soumission en mode édition : seuls les fichiers réellement resélectionnés
// sont uploadés puis inclus dans le payload, pour ne pas écraser les pièces
// jointes existantes avec une collection vide.
const submitEdit = handleSubmit(
  async (values: any) => {
    if (!editingBookingId.value) return
    try {
      const payload: Record<string, any> = {
        eventActivityType: values.eventActivityType || null,
        title: values.title,
        lastName: values.lastName,
        firstName: values.firstName,
        organization: values.organization,
        role: values.role || null,
        email: values.email,
        phone: values.phone || null,
        slots: values.slots,
        participantCount: values.participantCount,
        additionalInformation: values.additionalInformation
      }

      const hasNewAgenda = values.agenda instanceof File
      const hasNewResourceDocuments =
        Array.isArray(values.resourceDocument) && values.resourceDocument.length > 0
      const hasNewOtherDocuments =
        Array.isArray(values.otherDocument) && values.otherDocument.length > 0

      if (hasNewAgenda || hasNewResourceDocuments || hasNewOtherDocuments) {
        const [agendaFile, resourceFiles, otherFiles] = await Promise.all([
          hasNewAgenda ? FileUploader.uploadFile(values.agenda) : Promise.resolve(null),
          hasNewResourceDocuments
            ? Promise.all(
                (values.resourceDocument as File[]).map((f) => FileUploader.uploadFile(f))
              )
            : Promise.resolve([]),
          hasNewOtherDocuments
            ? Promise.all((values.otherDocument as File[]).map((f) => FileUploader.uploadFile(f)))
            : Promise.resolve([])
        ])

        // Remplace l'agenda si un nouveau a été fourni, sinon conserve l'existant.
        const keptAgenda = hasNewAgenda
          ? []
          : (
              editingBooking.value?.bookingAttachments?.filter((a: any) => a.type === 'AGENDA') ??
              []
            ).map((a: any) => ({ fileObject: a.fileObject['@id'] ?? a.fileObject, type: 'AGENDA' }))
        const keptResourceDocuments = hasNewResourceDocuments
          ? []
          : (
              editingBooking.value?.bookingAttachments?.filter(
                (a: any) => a.type === 'RESOURCE_DOCUMENT'
              ) ?? []
            ).map((a: any) => ({
              fileObject: a.fileObject['@id'] ?? a.fileObject,
              type: 'RESOURCE_DOCUMENT'
            }))
        const keptOtherDocuments = hasNewOtherDocuments
          ? []
          : (
              editingBooking.value?.bookingAttachments?.filter((a: any) => a.type === 'OTHER') ?? []
            ).map((a: any) => ({ fileObject: a.fileObject['@id'] ?? a.fileObject, type: 'OTHER' }))

        payload.bookingAttachments = [
          ...keptAgenda,
          ...(agendaFile ? [{ fileObject: agendaFile['@id'], type: 'AGENDA' }] : []),
          ...keptResourceDocuments,
          ...resourceFiles.map((f: any) => ({ fileObject: f['@id'], type: 'RESOURCE_DOCUMENT' })),
          ...keptOtherDocuments,
          ...otherFiles.map((f: any) => ({ fileObject: f['@id'], type: 'OTHER' }))
        ]
      }
      // Si aucun nouveau fichier : on n'inclut pas bookingAttachments dans le
      // payload, donc l'API ne touche pas à la collection existante.

      await SpacesService.patchBookingEdit(editingBookingId.value, payload as any)
      addNotification(i18n.t('divercity.booking.editSuccess'), NotificationType.SUCCESS)
      router.push({ name: 'myDiverCityBookings' })
    } catch (error) {
      addNotification(
        i18n.t('divercity.booking.errors.submit'),
        NotificationType.ERROR,
        error as string
      )
    }
  },
  (errors) => {
    console.error('Booking edit submission errors:', errors)
    addNotification(i18n.t('forms.errors'), NotificationType.ERROR)
  }
)

async function submitInformationSource() {
  if (!createdBookingId.value) {
    router.push({ name: 'divercitySpace' })
    return
  }
  const selected = sourceForm.informationSource.value.value as string | null
  if (!selected) {
    router.push({ name: 'divercitySpace' })
    return
  }
  try {
    if (selected === 'other') {
      if (otherSourceValue.value.trim()) {
        await SpacesService.patchBookingInformationSource(
          createdBookingId.value,
          null,
          otherSourceValue.value.trim()
        )
      }
    } else {
      await SpacesService.patchBookingInformationSource(createdBookingId.value, selected)
    }
  } finally {
    router.push({ name: 'divercitySpace' })
  }
}

const hasParticipantCountExceeded = computed(() => {
  const count = form.participantCount.value.value as number
  const max = space.value?.maxCapacity
  return !!count && !!max && count > max
})
</script>

<style lang="scss">
.BookingFormView {
  max-width: $dim-container-w;
  margin: 4rem auto;

  &__informationSourceLabel {
    display: block;
    font-weight: 600;
    margin-bottom: 0.5rem;
  }

  &__informationSourceGroup {
    .v-label {
      opacity: 1;
      color: rgb(var(--v-theme-on-surface));
    }

    .v-selection-control {
      align-items: flex-start;
    }

    .v-selection-control__wrapper {
      margin-top: 0.15rem;
    }
  }

  &__type {
    margin: 1rem 0 0.5rem;
  }

  &__topActions {
    display: flex;
    margin-top: 1rem;
  }

  &__attachedFiles {
    display: flex;
    flex-wrap: wrap;
    margin-top: 0.5rem;
  }

  &__existingFile {
    display: flex;
    align-items: center;
    color: rgb(var(--v-theme-main-blue));
    text-decoration: none;
    font-size: $font-size-sm;

    &:hover {
      text-decoration: underline;
    }
  }

  &__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
  }

  &__actions {
    display: flex;
    justify-content: space-between;
    margin-top: 2rem;
  }

  &__done {
    text-align: center;
    max-width: 30rem;
    margin: 0 auto;

    .Form--booking {
      text-align: left;
      margin-top: 2rem;
    }
  }

  &__doneMessage {
    white-space: pre-line;
  }

  &__dateField {
    input[type='date'] {
      position: relative;
    }

    input[type='date']::-webkit-calendar-picker-indicator {
      position: absolute;
      right: 0.75rem;
      top: 50%;
      transform: translateY(-50%);
      cursor: pointer;
    }
  }
}
</style>
