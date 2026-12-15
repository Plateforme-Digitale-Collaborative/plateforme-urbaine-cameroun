<?php

namespace App\Entity\DiverCity;

use App\Repository\DiverCity\BookingSlotRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Une journée d'une réservation : une date et ses horaires.
 *
 * Une réservation couvre une plage de dates (du `date` du premier créneau au
 * `date` du dernier) avec un créneau par jour. Les horaires peuvent être
 * identiques pour tous les jours ou différents d'un jour à l'autre.
 *
 * L'unicité (réservation, date) est vérifiée par validation
 * (Booking::validateSlotDates) et non par un index unique : lors d'une
 * modification, Doctrine insère les nouveaux créneaux avant de supprimer
 * les anciens, ce qui violerait un index unique si une date est conservée.
 */
#[ORM\Entity(repositoryClass: BookingSlotRepository::class)]
#[ORM\Table(name: 'booking_slot', schema: 'divercity')]
#[ORM\Index(name: 'idx_booking_slot_date', columns: ['date'])]
#[Assert\Callback('validateTimes')]
class BookingSlot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Booking::class, inversedBy: 'slots')]
    #[ORM\JoinColumn(name: 'booking_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?Booking $booking = null;

    #[ORM\Column(type: 'date')]
    #[Assert\NotNull]
    #[Groups([Booking::GROUP_WRITE, Booking::GROUP_EDIT])]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column(type: 'time')]
    #[Assert\NotNull]
    #[Groups([Booking::GROUP_WRITE, Booking::GROUP_EDIT])]
    private ?\DateTimeInterface $startTime = null;

    #[ORM\Column(type: 'time')]
    #[Assert\NotNull]
    #[Groups([Booking::GROUP_WRITE, Booking::GROUP_EDIT])]
    private ?\DateTimeInterface $endTime = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): ?Booking
    {
        return $this->booking;
    }

    public function setBooking(?Booking $booking): static
    {
        $this->booking = $booking;

        return $this;
    }

    public function getDate(): ?\DateTimeInterface
    {
        return $this->date;
    }

    #[Groups([Booking::GROUP_READ, Booking::GROUP_PUBLIC])]
    #[SerializedName('date')]
    public function getDateFormat(): ?string
    {
        return $this->date?->format('Y-m-d');
    }

    public function setDate(\DateTimeInterface $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getStartTime(): ?\DateTimeInterface
    {
        return $this->startTime;
    }

    #[Groups([Booking::GROUP_READ, Booking::GROUP_PUBLIC])]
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

    #[Groups([Booking::GROUP_READ, Booking::GROUP_PUBLIC])]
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

    /**
     * Durée du créneau en heures (0 si les horaires sont incomplets).
     */
    public function getDurationHours(): float
    {
        if (null === $this->startTime || null === $this->endTime) {
            return 0.0;
        }

        $start = (int) $this->startTime->format('H') + (int) $this->startTime->format('i') / 60;
        $end = (int) $this->endTime->format('H') + (int) $this->endTime->format('i') / 60;

        return max(0.0, $end - $start);
    }

    public function validateTimes(ExecutionContextInterface $context): void
    {
        if (null === $this->startTime || null === $this->endTime) {
            return;
        }

        if ($this->endTime->format('H:i') <= $this->startTime->format('H:i')) {
            $context->buildViolation(sprintf(
                'Le %s : l\'heure de fin doit être postérieure à l\'heure de début.',
                $this->date?->format('d/m/Y') ?? '?'
            ))
                ->atPath('endTime')
                ->addViolation();
        }
    }
}
