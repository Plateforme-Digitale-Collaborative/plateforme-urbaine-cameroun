<?php

namespace App\Entity\DiverCity;

use App\Entity\File\FileObject;
use App\Repository\DiverCity\BookingAttachmentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Pièce jointe typée d'une réservation : ordre du jour, document ressource
 * (avec titre défini par le demandeur) ou autre document.
 */
#[ORM\Entity(repositoryClass: BookingAttachmentRepository::class)]
#[ORM\Table(name: 'booking_attachment', schema: 'divercity')]
// Index créé par les migrations : déclaré ici pour que doctrine:migrations:diff arrête de le supprimer.
#[ORM\Index(name: 'idx_booking_attachment_type', columns: ['booking_id', 'type'])]
class BookingAttachment
{
    public const TYPE_AGENDA = 'AGENDA';
    public const TYPE_RESOURCE_DOCUMENT = 'RESOURCE_DOCUMENT';
    public const TYPE_OTHER = 'OTHER';

    public const TYPES = [self::TYPE_AGENDA, self::TYPE_RESOURCE_DOCUMENT, self::TYPE_OTHER];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups([Booking::GROUP_READ])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Booking::class, inversedBy: 'bookingAttachments')]
    #[ORM\JoinColumn(name: 'booking_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?Booking $booking = null;

    #[ORM\ManyToOne(targetEntity: FileObject::class)]
    #[ORM\JoinColumn(name: 'file_object_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    #[Groups([Booking::GROUP_READ, Booking::GROUP_WRITE])]
    private ?FileObject $fileObject = null;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(choices: self::TYPES)]
    #[Groups([Booking::GROUP_READ, Booking::GROUP_WRITE])]
    private ?string $type = null;

    #[Gedmo\Timestampable(on: 'create')]
    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups([Booking::GROUP_READ])]
    private ?\DateTimeInterface $createdAt = null;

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

    public function getFileObject(): ?FileObject
    {
        return $this->fileObject;
    }

    public function setFileObject(?FileObject $fileObject): static
    {
        $this->fileObject = $fileObject;

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }
}
