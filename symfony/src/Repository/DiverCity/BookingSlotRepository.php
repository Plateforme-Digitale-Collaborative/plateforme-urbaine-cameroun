<?php

namespace App\Repository\DiverCity;

use App\Entity\DiverCity\Booking;
use App\Entity\DiverCity\BookingSlot;
use App\Entity\DiverCity\Space;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<BookingSlot>
 */
class BookingSlotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BookingSlot::class);
    }

    /**
     * Créneaux (jours) des réservations acceptées sur un espace, dans une
     * plage de dates : alimente l'endpoint de disponibilités et le taux
     * d'occupation.
     *
     * @return BookingSlot[]
     */
    public function findAcceptedBetween(Space $space, \DateTimeInterface $dateFrom, \DateTimeInterface $dateTo): array
    {
        return $this->createQueryBuilder('sl')
            ->addSelect('b')
            ->innerJoin('sl.booking', 'b')
            ->innerJoin('b.status', 's')
            ->andWhere('b.space = :space')
            ->andWhere('sl.date >= :dateFrom')
            ->andWhere('sl.date <= :dateTo')
            ->andWhere('s.code = :acceptedCode')
            ->setParameter('space', $space)
            ->setParameter('dateFrom', $dateFrom, 'date')
            ->setParameter('dateTo', $dateTo, 'date')
            ->setParameter('acceptedCode', 'ACCEPTEE')
            ->orderBy('sl.date', 'ASC')
            ->addOrderBy('sl.startTime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Empreinte des créneaux tels qu'ils sont EN BASE (lecture SQL directe,
     * indépendante des entités déjà modifiées en mémoire). Sert à savoir si
     * une modification de réservation touche aux jours/horaires.
     */
    public function getStoredScheduleSignature(Uuid $bookingId): string
    {
        $rows = $this->getEntityManager()->getConnection()->fetchFirstColumn(
            "SELECT to_char(date, 'YYYY-MM-DD') || ' ' || to_char(start_time, 'HH24:MI') || '-' || to_char(end_time, 'HH24:MI')
               FROM divercity.booking_slot WHERE booking_id = :id ORDER BY date",
            ['id' => $bookingId->toRfc4122()]
        );

        return implode('|', $rows);
    }

    public static function scheduleSignature(Booking $booking): string
    {
        return implode('|', array_map(
            static fn (BookingSlot $slot): string => sprintf(
                '%s %s-%s',
                $slot->getDate()?->format('Y-m-d'),
                $slot->getStartTime()?->format('H:i'),
                $slot->getEndTime()?->format('H:i'),
            ),
            $booking->getSortedSlots()
        ));
    }
}
