<?php

namespace App\Entity\DiverCity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Resource;
use App\Entity\User\User;
use App\Repository\DiverCity\BookingRepository;
use App\Security\Voter\DiverCity\SpaceScopedVoter;
use App\Services\Service\DiverCity\BusinessHours;
use App\Services\State\Processor\DiverCity\BookingCancellationProcessor;
use App\Services\State\Processor\DiverCity\BookingEditProcessor;
use App\Services\State\Processor\DiverCity\BookingInformationSourceProcessor;
use App\Services\State\Processor\DiverCity\BookingResourcesProcessor;
use App\Services\State\Processor\DiverCity\BookingSubmissionProcessor;
use App\Services\State\Processor\DiverCity\BookingWorkflowProcessor;
use App\Services\State\Provider\DiverCity\ManagedBookingsProvider;
use App\Services\State\Provider\DiverCity\MyBookingsProvider;
use App\Services\State\Provider\DiverCity\PublicBookingsProvider;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\Table(name: 'booking', schema: 'divercity')]
#[ORM\HasLifecycleCallbacks]
#[Assert\Callback('validateRequiredAttachments')]
#[Assert\Callback('validateSlotDates')]
#[Assert\Callback('validateRequiredContactFields')]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_ADMIN')"),
        new GetCollection(
            uriTemplate: '/divercity/bookings/managed',
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            provider: ManagedBookingsProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/divercity/bookings/mine',
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            provider: MyBookingsProvider::class,
            paginationItemsPerPage: 20,
        ),
        new GetCollection(
            uriTemplate: '/divercity/bookings/public',
            normalizationContext: ['groups' => [self::GROUP_PUBLIC]],
            provider: PublicBookingsProvider::class,
        ),
        new Get(security: "is_granted('".SpaceScopedVoter::MANAGE_SPACE."', object) or object.getUser() == user"),
        new Post(
            security: "is_granted('IS_AUTHENTICATED_FULLY')",
            processor: BookingSubmissionProcessor::class
        ),
        new Patch(
            uriTemplate: '/divercity/bookings/{id}/information-source',
            security: 'object.getUser() == user',
            processor: BookingInformationSourceProcessor::class
        ),
        // Workflow de validation (cf. BookingWorkflowProcessor) :
        // 1. l'Office Manager (ou la Coordo) refuse ou transmet à la Direction
        new Patch(
            uriTemplate: '/divercity/bookings/{id}/office-review',
            name: self::OPERATION_OFFICE_REVIEW,
            security: "is_granted('".SpaceScopedVoter::MANAGE_SPACE."', object)",
            denormalizationContext: ['groups' => [self::GROUP_WORKFLOW]],
            processor: BookingWorkflowProcessor::class
        ),
        // 2. la Direction accepte ou refuse
        new Patch(
            uriTemplate: '/divercity/bookings/{id}/direction-decision',
            name: self::OPERATION_DIRECTION_DECISION,
            security: "is_granted('".SpaceScopedVoter::MANAGE_SPACE."', object)",
            denormalizationContext: ['groups' => [self::GROUP_WORKFLOW]],
            processor: BookingWorkflowProcessor::class
        ),
        // 3. l'Office Manager (ou la Coordo) notifie la décision au visiteur
        new Patch(
            uriTemplate: '/divercity/bookings/{id}/notify-visitor',
            name: self::OPERATION_NOTIFY_VISITOR,
            security: "is_granted('".SpaceScopedVoter::MANAGE_SPACE."', object)",
            denormalizationContext: ['groups' => [self::GROUP_WORKFLOW]],
            processor: BookingWorkflowProcessor::class
        ),
        new Patch(
            uriTemplate: '/divercity/bookings/{id}/cancel',
            security: "is_granted('".SpaceScopedVoter::MANAGE_SPACE."', object) or object.getUser() == user",
            // denormalizationContext: ['groups' => [self::GROUP_ADMIN]],
            denormalizationContext: ['groups' => [self::GROUP_CANCEL]],
            processor: BookingCancellationProcessor::class
        ), // annulation par le demandeur ou un admin
        new Patch(
            uriTemplate: '/divercity/bookings/{id}/edit',
            security: 'object.getUser() == user',
            denormalizationContext: ['groups' => [self::GROUP_EDIT]],
            processor: BookingEditProcessor::class
        ),
        new Patch(
            uriTemplate: '/divercity/bookings/{id}/resources',
            security: "is_granted('".SpaceScopedVoter::MANAGE_SPACE."', object)",
            denormalizationContext: ['groups' => [self::GROUP_RESOURCES]],
            processor: BookingResourcesProcessor::class
        ),
    ],
    normalizationContext: ['groups' => [self::GROUP_READ]],
    denormalizationContext: ['groups' => [self::GROUP_WRITE]],
)]
class Booking
{
    public const GROUP_READ = 'divercity_booking:read';
    public const GROUP_WRITE = 'divercity_booking:write';
    public const GROUP_ADMIN = 'divercity_booking:admin'; // décision (statut, motifs, traitant)
    public const GROUP_PUBLIC = 'divercity_booking:public';
    public const GROUP_CANCEL = 'divercity_booking:cancel';
    public const GROUP_EDIT = 'divercity_booking:edit';
    public const GROUP_RESOURCES = 'divercity_booking:resources';
    public const GROUP_WORKFLOW = 'divercity_booking:workflow';

    public const OPERATION_OFFICE_REVIEW = 'divercity_booking_office_review';
    public const OPERATION_DIRECTION_DECISION = 'divercity_booking_direction_decision';
    public const OPERATION_NOTIFY_VISITOR = 'divercity_booking_notify_visitor';

    /** Actions possibles à l'étape « examen par l'Office Manager ». */
    public const ACTION_FORWARD = 'forward';
    public const ACTION_REFUSE = 'refuse';
    /** Actions possibles à l'étape « décision de la Direction ». */
    public const ACTION_ACCEPT = 'accept';

    /** Étapes du workflow, exposées aux gestionnaires (workflowStep). */
    public const STEP_OFFICE_REVIEW = 'OFFICE_REVIEW';
    public const STEP_DIRECTION_DECISION = 'DIRECTION_DECISION';
    public const STEP_VISITOR_NOTIFICATION = 'VISITOR_NOTIFICATION';

    /** Délais du workflow, en heures ouvrées (hors week-end). */
    public const OFFICE_REVIEW_HOURS = 48;
    public const DIRECTION_DECISION_HOURS = 24;
    public const VISITOR_NOTIFICATION_HOURS = 24;

    /** Sécurité des propriétés réservées aux gestionnaires de l'espace. */
    private const MANAGER_ONLY = "is_granted('MANAGE_SPACE', object)";

    /** Nombre maximum de jours couverts par une même réservation. */
    public const MAX_SLOTS = 31;

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[Groups([self::GROUP_READ, self::GROUP_PUBLIC])]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(inversedBy: 'bookings')]
    #[ORM\JoinColumn(name: 'space_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE])]
    private ?Space $space = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false)]
    #[Groups([self::GROUP_READ])]
    private ?User $user = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'processing_user_id', referencedColumnName: 'id')]
    #[Groups([self::GROUP_READ, self::GROUP_ADMIN])]
    private ?User $processingUser = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'status_id', referencedColumnName: 'id', nullable: false)]
    #[Groups([self::GROUP_READ, self::GROUP_ADMIN])]
    private ?Status $status = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'event_activity_type_id', referencedColumnName: 'id')]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_PUBLIC, self::GROUP_EDIT])]
    private ?EventActivityType $eventActivityType = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'information_source_id', referencedColumnName: 'id')]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE])]
    private ?InformationSource $informationSource = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE])]
    private ?string $informationSourceOther = null;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_PUBLIC, self::GROUP_EDIT])]
    private ?string $title = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_EDIT])]
    private ?string $lastName = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_EDIT])]
    private ?string $firstName = null;

    #[ORM\Column(length: 150, nullable: true)]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_PUBLIC, self::GROUP_EDIT])]
    private ?string $organization = null;

    // Obligatoire sauf réservation simplifiée (cf. validateRequiredContactFields).
    #[ORM\Column(length: 150, nullable: true)]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_EDIT])]
    private ?string $role = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_EDIT])]
    private ?string $email = null;

    // Obligatoire sauf réservation simplifiée (cf. validateRequiredContactFields).
    #[ORM\Column(length: 30, nullable: true)]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_EDIT])]
    private ?string $phone = null;

    /**
     * Réservation simplifiée, saisie par un administrateur de l'espace :
     * rôle du demandeur, contact, ordre du jour et documents ressources
     * deviennent facultatifs. Fixée à la création, non modifiable ensuite.
     */
    #[ORM\Column(options: ['default' => false])]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE])]
    private bool $isSimplified = false;

    /*
     * date / endDate / startTime / endTime : résumé dénormalisé des créneaux
     * (premier jour, dernier jour, horaires du premier jour), recalculé à
     * chaque modification de `slots`. Conservés en colonnes pour les tris,
     * filtres et KPI ; la source de vérité est la collection `slots`.
     */
    #[ORM\Column(type: 'date')]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column(type: 'date')]
    private ?\DateTimeInterface $endDate = null;

    #[ORM\Column(type: 'time')]
    private ?\DateTimeInterface $startTime = null;

    #[ORM\Column(type: 'time')]
    private ?\DateTimeInterface $endTime = null;

    /**
     * Un créneau par jour réservé, triés par date.
     *
     * @var Collection<int, BookingSlot>
     */
    #[ORM\OneToMany(targetEntity: BookingSlot::class, mappedBy: 'booking', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['date' => 'ASC'])]
    #[Assert\Count(
        min: 1,
        max: self::MAX_SLOTS,
        minMessage: 'Veuillez choisir au moins une date.',
        maxMessage: 'Une réservation ne peut pas dépasser {{ limit }} jours.',
    )]
    #[Assert\Valid]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_PUBLIC, self::GROUP_EDIT])]
    private Collection $slots;

    #[ORM\Column]
    #[Assert\Positive]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_PUBLIC, self::GROUP_EDIT])]
    private ?int $participantCount = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_EDIT])]
    private ?string $additionalInformation = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups([self::GROUP_READ, self::GROUP_ADMIN])]
    private ?string $refusalReason = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups([self::GROUP_READ, self::GROUP_ADMIN, self::GROUP_CANCEL])]
    private ?string $cancellationReason = null;

    #[Gedmo\Timestampable(on: 'create')]
    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups([self::GROUP_READ])]
    private ?\DateTimeInterface $submittedAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[Groups([self::GROUP_READ, self::GROUP_ADMIN])]
    private ?\DateTimeInterface $processedAt = null;

    /*
     * Suivi du workflow de validation. Ces informations ne sont visibles que
     * des gestionnaires : le visiteur ne voit la décision de la Direction
     * qu'une fois qu'elle lui a été notifiée (statut final + motif).
     */
    #[ORM\Column(type: 'datetime', nullable: true)]
    #[ApiProperty(security: self::MANAGER_ONLY)]
    #[Groups([self::GROUP_READ])]
    private ?\DateTimeInterface $forwardedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'forwarded_by_id', referencedColumnName: 'id', onDelete: 'SET NULL')]
    private ?User $forwardedBy = null;

    /** ACCEPTEE ou REFUSEE, en attente de notification au visiteur. */
    #[ORM\Column(length: 20, nullable: true)]
    #[ApiProperty(security: self::MANAGER_ONLY)]
    #[Groups([self::GROUP_READ])]
    private ?string $directionDecision = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[ApiProperty(security: self::MANAGER_ONLY)]
    #[Groups([self::GROUP_READ])]
    private ?\DateTimeInterface $directionDecidedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'direction_decided_by_id', referencedColumnName: 'id', onDelete: 'SET NULL')]
    private ?User $directionDecidedBy = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[ApiProperty(security: self::MANAGER_ONLY)]
    #[Groups([self::GROUP_READ])]
    private ?string $directionRefusalReason = null;

    /** Dernières relances envoyées (au plus une par jour et par étape). */
    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $officeReminderSentAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $directionReminderSentAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $notifyReminderSentAt = null;

    /** Action demandée sur une étape du workflow (non persistée). */
    #[ApiProperty(readable: false)]
    #[Groups([self::GROUP_WORKFLOW])]
    private ?string $workflowAction = null;

    /** Motif de refus saisi avec l'action (non persisté tel quel). */
    #[ApiProperty(readable: false)]
    #[Groups([self::GROUP_WORKFLOW])]
    private ?string $workflowReason = null;

    /**
     * @var Collection<int, BookingAttachment>
     */
    #[ORM\OneToMany(targetEntity: BookingAttachment::class, mappedBy: 'booking', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_EDIT])]
    private Collection $bookingAttachments;

    /**
     * @var Collection<int, resource>
     */
    #[ORM\ManyToMany(targetEntity: Resource::class)]
    #[ORM\JoinTable(name: 'booking_resource', schema: 'divercity')]
    #[ORM\JoinColumn(name: 'booking_id', referencedColumnName: 'id')]
    #[ORM\InverseJoinColumn(name: 'resource_id', referencedColumnName: 'id')]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE, self::GROUP_RESOURCES])]
    private Collection $resources;

    /**
     * @var Collection<int, Notification>
     */
    #[ORM\OneToMany(targetEntity: Notification::class, mappedBy: 'booking', orphanRemoval: true)]
    private Collection $notifications;

    public function __construct()
    {
        $this->bookingAttachments = new ArrayCollection();
        $this->resources = new ArrayCollection();
        $this->notifications = new ArrayCollection();
        $this->slots = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getSpace(): ?Space
    {
        return $this->space;
    }

    public function setSpace(?Space $space): static
    {
        $this->space = $space;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getProcessingUser(): ?User
    {
        return $this->processingUser;
    }

    public function setProcessingUser(?User $processingUser): static
    {
        $this->processingUser = $processingUser;

        return $this;
    }

    public function getStatus(): ?Status
    {
        return $this->status;
    }

    public function setStatus(?Status $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getEventActivityType(): ?EventActivityType
    {
        return $this->eventActivityType;
    }

    public function setEventActivityType(?EventActivityType $eventActivityType): static
    {
        $this->eventActivityType = $eventActivityType;

        return $this;
    }

    public function getInformationSource(): ?InformationSource
    {
        return $this->informationSource;
    }

    public function setInformationSource(?InformationSource $informationSource): static
    {
        $this->informationSource = $informationSource;

        return $this;
    }

    public function getInformationSourceOther(): ?string
    {
        return $this->informationSourceOther;
    }

    public function setInformationSourceOther(?string $informationSourceOther): static
    {
        $this->informationSourceOther = $informationSourceOther;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getOrganization(): ?string
    {
        return $this->organization;
    }

    public function setOrganization(?string $organization): static
    {
        $this->organization = $organization;

        return $this;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(?string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function isSimplified(): bool
    {
        return $this->isSimplified;
    }

    /**
     * Accesseur utilisé par le serializer pour exposer « isSimplified ».
     */
    public function getIsSimplified(): bool
    {
        return $this->isSimplified;
    }

    public function setIsSimplified(bool $isSimplified): static
    {
        $this->isSimplified = $isSimplified;

        return $this;
    }

    public function getDate(): ?\DateTimeInterface
    {
        return $this->date;
    }

    #[Groups([self::GROUP_READ, self::GROUP_PUBLIC])]
    #[SerializedName('date')]
    public function getDateFormat(): ?string
    {
        return $this->date?->format('Y-m-d');
    }

    /**
     * Fixe la date du premier jour (résumé). Préférer addSlot() : le résumé
     * est recalculé à partir des créneaux.
     */
    public function setDate(\DateTimeInterface $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getEndDate(): ?\DateTimeInterface
    {
        return $this->endDate;
    }

    #[Groups([self::GROUP_READ, self::GROUP_PUBLIC])]
    #[SerializedName('endDate')]
    public function getEndDateFormat(): ?string
    {
        return $this->endDate?->format('Y-m-d');
    }

    /**
     * Vrai si tous les jours ont les mêmes horaires.
     */
    #[Groups([self::GROUP_READ, self::GROUP_PUBLIC])]
    public function isSameScheduleEveryDay(): bool
    {
        $schedules = [];
        foreach ($this->slots as $slot) {
            $schedules[$slot->getStartTime()?->format('H:i').'-'.$slot->getEndTime()?->format('H:i')] = true;
        }

        return count($schedules) <= 1;
    }

    /**
     * @return Collection<int, BookingSlot>
     */
    public function getSlots(): Collection
    {
        return $this->slots;
    }

    /**
     * Créneaux triés par date (la collection peut ne pas l'être avant flush).
     *
     * @return BookingSlot[]
     */
    public function getSortedSlots(): array
    {
        $slots = $this->slots->toArray();
        usort($slots, static fn (BookingSlot $a, BookingSlot $b): int => $a->getDate() <=> $b->getDate());

        return $slots;
    }

    public function addSlot(BookingSlot $slot): static
    {
        if (!$this->slots->contains($slot)) {
            $this->slots->add($slot);
            $slot->setBooking($this);
        }

        $this->refreshScheduleSummary();

        return $this;
    }

    public function removeSlot(BookingSlot $slot): static
    {
        if ($this->slots->removeElement($slot) && $slot->getBooking() === $this) {
            $slot->setBooking(null);
        }

        $this->refreshScheduleSummary();

        return $this;
    }

    /**
     * Recalcule date / endDate / startTime / endTime à partir des créneaux.
     */
    #[ORM\PrePersist]
    public function refreshScheduleSummary(): void
    {
        $slots = array_values(array_filter(
            $this->getSortedSlots(),
            static fn (BookingSlot $slot): bool => null !== $slot->getDate()
        ));

        if ([] === $slots) {
            return;
        }

        $first = $slots[0];
        $last = $slots[count($slots) - 1];

        $this->date = $first->getDate();
        $this->endDate = $last->getDate();

        if (null !== $first->getStartTime()) {
            $this->startTime = $first->getStartTime();
        }
        if (null !== $first->getEndTime()) {
            $this->endTime = $first->getEndTime();
        }
    }

    /**
     * Libellé de la période pour les notifications et mails :
     * « le 12/01/2027 » ou « du 12/01/2027 au 14/01/2027 ».
     */
    public function getPeriodLabel(): string
    {
        $start = $this->date?->format('d/m/Y') ?? '';
        $end = $this->endDate?->format('d/m/Y') ?? $start;

        return $start === $end ? 'le '.$start : sprintf('du %s au %s', $start, $end);
    }

    public function getStartTime(): ?\DateTimeInterface
    {
        return $this->startTime;
    }

    #[Groups([self::GROUP_READ, self::GROUP_PUBLIC])]
    #[SerializedName('startTime')]
    public function getStartTimeFormat(): ?string
    {
        return $this->startTime?->format('H:i');
    }

    public function setStartTime(\DateTimeInterface $startTime): static
    {
        $this->startTime = $startTime;

        return $this;
    }

    public function getEndTime(): ?\DateTimeInterface
    {
        return $this->endTime;
    }

    #[Groups([self::GROUP_READ, self::GROUP_PUBLIC])]
    #[SerializedName('endTime')]
    public function getEndTimeFormat(): ?string
    {
        return $this->endTime?->format('H:i');
    }

    public function setEndTime(\DateTimeInterface $endTime): static
    {
        $this->endTime = $endTime;

        return $this;
    }

    public function getParticipantCount(): ?int
    {
        return $this->participantCount;
    }

    public function setParticipantCount(int $participantCount): static
    {
        $this->participantCount = $participantCount;

        return $this;
    }

    public function getAdditionalInformation(): ?string
    {
        return $this->additionalInformation;
    }

    public function setAdditionalInformation(?string $additionalInformation): static
    {
        $this->additionalInformation = $additionalInformation;

        return $this;
    }

    public function getRefusalReason(): ?string
    {
        return $this->refusalReason;
    }

    public function setRefusalReason(?string $refusalReason): static
    {
        $this->refusalReason = $refusalReason;

        return $this;
    }

    public function getCancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function setCancellationReason(?string $cancellationReason): static
    {
        $this->cancellationReason = $cancellationReason;

        return $this;
    }

    public function getSubmittedAt(): ?\DateTimeInterface
    {
        return $this->submittedAt;
    }

    public function getProcessedAt(): ?\DateTimeInterface
    {
        return $this->processedAt;
    }

    public function setProcessedAt(?\DateTimeInterface $processedAt): static
    {
        $this->processedAt = $processedAt;

        return $this;
    }

    public function getForwardedAt(): ?\DateTimeInterface
    {
        return $this->forwardedAt;
    }

    public function getForwardedBy(): ?User
    {
        return $this->forwardedBy;
    }

    public function markForwarded(User $by, \DateTimeInterface $at): static
    {
        $this->forwardedBy = $by;
        $this->forwardedAt = $at;

        return $this;
    }

    public function getDirectionDecision(): ?string
    {
        return $this->directionDecision;
    }

    public function getDirectionDecidedAt(): ?\DateTimeInterface
    {
        return $this->directionDecidedAt;
    }

    public function getDirectionDecidedBy(): ?User
    {
        return $this->directionDecidedBy;
    }

    public function getDirectionRefusalReason(): ?string
    {
        return $this->directionRefusalReason;
    }

    public function setDirectionDecision(string $decision, ?string $refusalReason, User $by, \DateTimeInterface $at): static
    {
        $this->directionDecision = $decision;
        $this->directionRefusalReason = $refusalReason;
        $this->directionDecidedBy = $by;
        $this->directionDecidedAt = $at;

        return $this;
    }

    public function getOfficeReminderSentAt(): ?\DateTimeInterface
    {
        return $this->officeReminderSentAt;
    }

    public function setOfficeReminderSentAt(?\DateTimeInterface $at): static
    {
        $this->officeReminderSentAt = $at;

        return $this;
    }

    public function getDirectionReminderSentAt(): ?\DateTimeInterface
    {
        return $this->directionReminderSentAt;
    }

    public function setDirectionReminderSentAt(?\DateTimeInterface $at): static
    {
        $this->directionReminderSentAt = $at;

        return $this;
    }

    public function getNotifyReminderSentAt(): ?\DateTimeInterface
    {
        return $this->notifyReminderSentAt;
    }

    public function setNotifyReminderSentAt(?\DateTimeInterface $at): static
    {
        $this->notifyReminderSentAt = $at;

        return $this;
    }

    public function getWorkflowAction(): ?string
    {
        return $this->workflowAction;
    }

    public function setWorkflowAction(?string $workflowAction): static
    {
        $this->workflowAction = $workflowAction;

        return $this;
    }

    public function getWorkflowReason(): ?string
    {
        return $this->workflowReason;
    }

    public function setWorkflowReason(?string $workflowReason): static
    {
        $this->workflowReason = $workflowReason;

        return $this;
    }

    /**
     * Étape en cours du workflow, ou null si la réservation est clôturée
     * (acceptée, refusée ou annulée et notifiée).
     */
    #[ApiProperty(security: self::MANAGER_ONLY)]
    #[Groups([self::GROUP_READ])]
    public function getWorkflowStep(): ?string
    {
        return match ($this->status?->getCode()) {
            'EN_ATTENTE' => self::STEP_OFFICE_REVIEW,
            'EN_COURS_DE_TRAITEMENT' => null === $this->directionDecision
                ? self::STEP_DIRECTION_DECISION
                : self::STEP_VISITOR_NOTIFICATION,
            default => null,
        };
    }

    /**
     * Début du délai de l'étape en cours (soumission, transmission ou décision).
     */
    public function getWorkflowStepStartedAt(): ?\DateTimeInterface
    {
        return match ($this->getWorkflowStep()) {
            self::STEP_OFFICE_REVIEW => $this->submittedAt,
            self::STEP_DIRECTION_DECISION => $this->forwardedAt,
            self::STEP_VISITOR_NOTIFICATION => $this->directionDecidedAt,
            default => null,
        };
    }

    /**
     * Échéance de l'étape en cours (heures ouvrées, hors week-end).
     */
    public function getWorkflowDeadline(): ?\DateTimeImmutable
    {
        $startedAt = $this->getWorkflowStepStartedAt();
        if (null === $startedAt) {
            return null;
        }

        $hours = match ($this->getWorkflowStep()) {
            self::STEP_OFFICE_REVIEW => self::OFFICE_REVIEW_HOURS,
            self::STEP_DIRECTION_DECISION => self::DIRECTION_DECISION_HOURS,
            default => self::VISITOR_NOTIFICATION_HOURS,
        };

        return BusinessHours::add($startedAt, $hours);
    }

    #[ApiProperty(security: self::MANAGER_ONLY)]
    #[Groups([self::GROUP_READ])]
    #[SerializedName('workflowDeadline')]
    public function getWorkflowDeadlineFormat(): ?string
    {
        return $this->getWorkflowDeadline()?->format(\DateTimeInterface::ATOM);
    }

    #[ApiProperty(security: self::MANAGER_ONLY)]
    #[Groups([self::GROUP_READ])]
    public function isWorkflowOverdue(): bool
    {
        $deadline = $this->getWorkflowDeadline();

        return null !== $deadline && $deadline < new \DateTimeImmutable();
    }

    /**
     * @return Collection<int, BookingAttachment>
     */
    public function getBookingAttachments(): Collection
    {
        return $this->bookingAttachments;
    }

    public function addBookingAttachment(BookingAttachment $bookingAttachment): static
    {
        if (!$this->bookingAttachments->contains($bookingAttachment)) {
            $this->bookingAttachments->add($bookingAttachment);
            $bookingAttachment->setBooking($this);
        }

        return $this;
    }

    public function removeBookingAttachment(BookingAttachment $bookingAttachment): static
    {
        if ($this->bookingAttachments->removeElement($bookingAttachment)) {
            if ($bookingAttachment->getBooking() === $this) {
                $bookingAttachment->setBooking(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, BookingAttachment>
     */
    public function getAttachmentsByType(string $type): Collection
    {
        return $this->bookingAttachments->filter(
            fn (BookingAttachment $attachment) => $attachment->getType() === $type
        );
    }

    /**
     * Vérifie qu'au moins un ordre du jour et un document ressource ont été
     * fournis avant toute soumission de réservation.
     */
    /**
     * Rôle du demandeur et contact : obligatoires sauf réservation simplifiée.
     */
    public function validateRequiredContactFields(ExecutionContextInterface $context): void
    {
        if ($this->isSimplified) {
            return;
        }

        foreach (['role' => $this->role, 'phone' => $this->phone] as $path => $value) {
            if (null === $value || '' === trim($value)) {
                $context->buildViolation('Cette valeur ne doit pas être vide.')
                    ->atPath($path)
                    ->addViolation();
            }
        }
    }

    /**
     * Une même date ne peut apparaître qu'une fois dans une réservation.
     */
    public function validateSlotDates(ExecutionContextInterface $context): void
    {
        $seen = [];
        foreach ($this->slots as $slot) {
            $key = $slot->getDate()?->format('Y-m-d');
            if (null === $key) {
                continue;
            }
            if (isset($seen[$key])) {
                $context->buildViolation(sprintf('La date du %s est présente plusieurs fois.', $slot->getDate()->format('d/m/Y')))
                    ->atPath('slots')
                    ->addViolation();

                return;
            }
            $seen[$key] = true;
        }
    }

    public function validateRequiredAttachments(ExecutionContextInterface $context): void
    {
        // Réservation simplifiée : ordre du jour et documents ressources facultatifs.
        if ($this->isSimplified) {
            return;
        }

        $hasAgenda = false;
        $hasResourceDocument = false;

        foreach ($this->bookingAttachments as $attachment) {
            if (BookingAttachment::TYPE_AGENDA === $attachment->getType()) {
                $hasAgenda = true;
            }
            if (BookingAttachment::TYPE_RESOURCE_DOCUMENT === $attachment->getType()) {
                $hasResourceDocument = true;
            }
        }

        if (!$hasAgenda) {
            $context->buildViolation('Un ordre du jour est obligatoire.')
                ->atPath('bookingAttachments')
                ->addViolation();
        }

        if (!$hasResourceDocument) {
            $context->buildViolation('Un document ressource est obligatoire.')
                ->atPath('bookingAttachments')
                ->addViolation();
        }
    }

    /**
     * @return Collection<int, resource>
     */
    public function getResources(): Collection
    {
        return $this->resources;
    }

    public function addResource(Resource $resource): static
    {
        if (!$this->resources->contains($resource)) {
            $this->resources->add($resource);
        }

        return $this;
    }

    public function removeResource(Resource $resource): static
    {
        $this->resources->removeElement($resource);

        return $this;
    }

    /**
     * @return Collection<int, Notification>
     */
    public function getNotifications(): Collection
    {
        return $this->notifications;
    }
}
