import { i18n } from '@/plugins/i18n'
import { toTypedSchema } from '@vee-validate/zod'
import { useField, useForm } from 'vee-validate'
import { computed, ref, type Ref } from 'vue'
import { z } from 'zod'
import { CommonZodSchema } from '@/services/forms/CommonZodSchema'
import type { BookingSlot } from '@/models/interfaces/divercity/Booking'

export class BookingFormService {
  /**
   * @param isSimplified réservation simplifiée (saisie par un admin de l'espace) :
   *   rôle, contact, ordre du jour et documents ressources deviennent facultatifs.
   *   Réactif : le schéma suit le choix fait dans le formulaire.
   */
  static getBookingForm(
    defaults: Record<string, any> = {},
    isEditMode = false,
    isSimplified: Ref<boolean> = ref(false)
  ) {
    const zodModels = CommonZodSchema.getDefinitions()
    const required = i18n.t('forms.errorMessages.required')

    const buildSchema = (simplified: boolean) => {
      // Pièces jointes facultatives en édition (seule une nouvelle sélection
      // remplace l'existant) et pour une réservation simplifiée.
      const attachmentsOptional = isEditMode || simplified

      return z.object({
        // Étape 1 — Identification du demandeur
        lastName: z.string({ required_error: i18n.t('forms.errorMessages.required') }).min(1),
        firstName: z.string({ required_error: i18n.t('forms.errorMessages.required') }).min(1),
        organization: z.string().optional(),
        role: simplified
          ? z.string().optional().nullable()
          : z.string({ required_error: required }).min(1, { message: required }),
        email: zodModels.email,
        phone: simplified
          ? z.string().optional().nullable()
          : z.string({ required_error: required }).min(1, { message: required }),

        // Étape 2 — Informations sur l'évènement / activité
        title: z.string({ required_error: i18n.t('forms.errorMessages.required') }).min(1),
        // Toujours obligatoire, réservation simplifiée ou non.
        eventActivityType: z
          .string({ required_error: required, invalid_type_error: required })
          .min(1, { message: required }),
        agenda: attachmentsOptional
          ? z.instanceof(File).optional().nullable()
          : z.instanceof(File, { message: required }),
        resourceDocument: attachmentsOptional
          ? z.array(z.instanceof(File)).optional().nullable()
          : z.array(z.instanceof(File)).min(1, { message: required }),
        otherDocument: z.array(z.instanceof(File)).optional().nullable(),
        additionalInformation: z.string().optional(),
        participantCount: z
          .number({ required_error: i18n.t('forms.errorMessages.required') })
          .positive({ message: i18n.t('forms.errorMessages.positive') }),

        // Étape 3 — Créneau souhaité : un créneau (date + horaires) par jour,
        // de la date de début à la date de fin.
        slots: z
          .array(
            z
              .object({
                date: z.string().min(1),
                startTime: z.string().min(1, { message: i18n.t('forms.errorMessages.required') }),
                endTime: z.string().min(1, { message: i18n.t('forms.errorMessages.required') })
              })
              .refine((slot) => slot.endTime > slot.startTime, {
                message: i18n.t('divercity.booking.schedule.endBeforeStart')
              }),
            { required_error: i18n.t('divercity.booking.schedule.datesRequired') }
          )
          .min(1, { message: i18n.t('divercity.booking.schedule.datesRequired') })
      })
    }

    const { errors, handleSubmit, isSubmitting, values, setValues } = useForm({
      initialValues: defaults,
      validationSchema: computed(() => toTypedSchema(buildSchema(isSimplified.value)))
    })

    const form = {
      lastName: useField<string>('lastName', '', { validateOnValueUpdate: false }),
      firstName: useField<string>('firstName', '', { validateOnValueUpdate: false }),
      organization: useField<string>('organization', '', { validateOnValueUpdate: false }),
      role: useField<string>('role', '', { validateOnValueUpdate: false }),
      email: useField<string>('email', '', { validateOnValueUpdate: false }),
      phone: useField<string>('phone', '', { validateOnValueUpdate: false }),
      title: useField<string>('title', '', { validateOnValueUpdate: false }),
      eventActivityType: useField<string | null>('eventActivityType', '', {
        validateOnValueUpdate: false
      }),
      agenda: useField<File | null>('agenda', '', { validateOnValueUpdate: false }),
      resourceDocument: useField<File[] | null>('resourceDocument', '', {
        validateOnValueUpdate: false
      }),
      otherDocument: useField<File[] | null>('otherDocument', '', {
        validateOnValueUpdate: false
      }),
      additionalInformation: useField<string>('additionalInformation', '', {
        validateOnValueUpdate: false
      }),
      participantCount: useField<number>('participantCount', '', { validateOnValueUpdate: false }),
      slots: useField<BookingSlot[]>('slots', '', { validateOnValueUpdate: false })
    }

    const stepFields: Record<number, (keyof typeof form)[]> = {
      1: ['lastName', 'firstName', 'organization', 'role', 'email', 'phone'],
      2: [
        'title',
        'eventActivityType',
        'agenda',
        'resourceDocument',
        'otherDocument',
        'additionalInformation',
        'participantCount'
      ],
      3: ['slots']
    }

    return { form, errors, handleSubmit, isSubmitting, values, setValues, stepFields }
  }

  static getInformationSourceForm() {
    const schema = z.object({
      informationSource: z.string({ required_error: i18n.t('forms.errorMessages.required') })
    })

    const { handleSubmit, isSubmitting } = useForm({
      validationSchema: toTypedSchema(schema)
    })

    const form = {
      informationSource: useField('informationSource', '', { validateOnValueUpdate: false })
    }

    return { form, handleSubmit, isSubmitting }
  }
}
