import type { AdministrativeScope } from '@/models/enums/AdministrativeScope'
import type { BeneficiaryType } from '@/models/enums/contents/BeneficiaryType'
import type { Status } from '@/models/enums/contents/Status'
import type { TechnicalMaturity } from '@/models/enums/contents/TechnicalMaturity'
import type { FinancialStatus } from '@/models/enums/contents/FinancialStatus'
import type { Actor } from '@/models/interfaces/Actor'
import type { ContentImageFromUserFile } from '@/models/interfaces/ContentImage'
import type { iri, SymfonyRelation } from '@/models/interfaces/SymfonyRelation'
import type { Blameable } from '@/models/interfaces/common/Blameable'
import type { Localizable } from '@/models/interfaces/common/Localizable'
import type { ThematicItem } from '@/models/interfaces/common/ThematicItem'
import type { Timestampable } from '@/models/interfaces/common/Timestampable'
import type { Validateable } from '@/models/interfaces/common/Validateable'
import type { BaseMediaObject } from '@/models/interfaces/object/MediaObject'
import type { ProjectFinancingType } from '../enums/contents/ProjectFinancingType'
import type { Admin1Boundary, Admin3Boundary } from './AdminBoundaries'
import type { BanocItem } from './common/BanocItem'
import type { ODDItem } from './common/ODDItem'

export interface ProjectResourceAttachment {
  '@id'?: string
  fileObject: BaseMediaObject | iri
}

export interface Project
  extends
    Timestampable,
    Validateable,
    Blameable,
    Localizable,
    ThematicItem,
    SymfonyRelation,
    ODDItem,
    BanocItem {
  id: string
  name: string
  slug: string
  calendar: string
  deliverables: string
  status: Status
  description: string
  images: BaseMediaObject[]
  externalImages: string[]
  partners: BaseMediaObject[]
  administrativeScopes: AdministrativeScope[]
  admin1List?: Admin1Boundary[]
  admin3List?: Admin3Boundary[]
  beneficiaryTypes: BeneficiaryType[]
  focalPointName: string
  focalPointPosition: string
  focalPointEmail: string
  focalPointTel: string
  focalPointPhoto: string
  website: string
  logo?: BaseMediaObject
  financingTypes: ProjectFinancingType[]
  actorsInCharge: Partial<Actor>[]
  otherActorInCharge?: string
  actor: Partial<Actor>
  otherActor?: string
  creatorMessage?: string
  // --- Nouveaux champs ---
  technicalMaturity?: TechnicalMaturity | null
  financialStatus?: FinancialStatus | null
  totalBudget?: number | null
  mobilizedFunds?: number | null
  readonly residualGap?: number | null
  resources: ProjectResourceAttachment[]
}

export interface ProjectSubmission extends Omit<Project, 'actor' | 'logo'> {
  actor: iri
  logo: string
  logoToUpload: ContentImageFromUserFile
  imagesToUpload: ContentImageFromUserFile[]
  imagesPartnerToUpload: ContentImageFromUserFile[]
  resourcesToUpload: ContentImageFromUserFile[]
}
