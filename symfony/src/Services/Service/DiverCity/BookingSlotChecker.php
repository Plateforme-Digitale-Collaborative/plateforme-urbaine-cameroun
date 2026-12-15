<?php

namespace App\Services\Service\DiverCity;

use App\Entity\DiverCity\Booking;
use App\Repository\DiverCity\BlockedPeriodRepository;
use App\Repository\DiverCity\BookingRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Règles de gestion sur les créneaux (jours) d'une réservation, partagées
 * entre la soumission, la modification et la décision :
 *   - aucun jour dans le passé, et 72h ouvrées de délai minimum avant le
 *     premier jour (les week-ends ne comptent pas, cf. BusinessHours) : ce
 *     délai couvre l'examen par l'Office Manager (48h) puis la validation
 *     par la Direction (24h)
 *   - aucun jour en conflit avec une réservation déjà acceptée
 *   - aucun jour dans une période bloquée par un admin.
 *
 * Les messages d'erreur citent la date concernée, pour que le demandeur
 * sache quel jour corriger.
 */
class BookingSlotChecker
{
    /** Délai minimum avant le premier jour, en heures ouvrées (hors week-end). */
    public const MINIMUM_ADVANCE_HOURS = 72;

    public function __construct(
        private readonly BookingRepository $bookingRepository,
        private readonly BlockedPeriodRepository $blockedPeriodRepository,
    ) {
    }

    public function assertNotTooSoon(Booking $booking): void
    {
        $this->assertNotInPast($booking);

        $minimum = self::getEarliestBookableStart();

        foreach ($booking->getSortedSlots() as $slot) {
            if ($this->slotStart($slot->getDate(), $slot->getStartTime()) < $minimum) {
                throw new UnprocessableEntityHttpException(sprintf('Les réservations doivent être effectuées au moins %dh ouvrées à l\'avance (week-ends non compris). Le créneau le plus proche disponible est le %s.', self::MINIMUM_ADVANCE_HOURS, $minimum->format('d/m/Y à H:i')));
            }
        }
    }

    /**
     * Aucun jour dans le passé. Seule règle de délai appliquée aux demandes
     * spéciales (réservations simplifiées saisies par l'équipe).
     */
    public function assertNotInPast(Booking $booking): void
    {
        $slots = $booking->getSortedSlots();
        if ([] === $slots) {
            throw new UnprocessableEntityHttpException('Veuillez choisir au moins une date.');
        }

        $now = new \DateTimeImmutable();
        foreach ($slots as $slot) {
            if ($this->slotStart($slot->getDate(), $slot->getStartTime()) < $now) {
                throw new UnprocessableEntityHttpException(sprintf('Le créneau du %s est déjà passé.', $slot->getDate()->format('d/m/Y')));
            }
        }
    }

    /**
     * Premier instant réservable : maintenant + 72h ouvrées.
     */
    public static function getEarliestBookableStart(?\DateTimeInterface $now = null): \DateTimeImmutable
    {
        return BusinessHours::add($now ?? new \DateTimeImmutable(), self::MINIMUM_ADVANCE_HOURS);
    }

    public function assertNoConflict(Booking $booking, bool $excludeItself = false): void
    {
        foreach ($booking->getSortedSlots() as $slot) {
            if ($this->bookingRepository->hasConflictingBooking(
                $booking->getSpace(),
                $slot->getDate(),
                $slot->getStartTime(),
                $slot->getEndTime(),
                $excludeItself ? $booking->getId() : null,
            )) {
                throw new UnprocessableEntityHttpException(sprintf('Le créneau du %s (%s - %s) est déjà réservé.', $slot->getDate()->format('d/m/Y'), $slot->getStartTime()->format('H:i'), $slot->getEndTime()->format('H:i')));
            }
        }
    }

    public function assertNotBlocked(Booking $booking): void
    {
        foreach ($booking->getSortedSlots() as $slot) {
            if ($this->blockedPeriodRepository->isPeriodBlocked(
                $booking->getSpace(),
                $slot->getDate(),
                $slot->getStartTime(),
                $slot->getEndTime(),
            )) {
                throw new UnprocessableEntityHttpException(sprintf('Le créneau du %s (%s - %s) est indisponible.', $slot->getDate()->format('d/m/Y'), $slot->getStartTime()->format('H:i'), $slot->getEndTime()->format('H:i')));
            }
        }
    }

    private function slotStart(\DateTimeInterface $date, \DateTimeInterface $startTime): \DateTimeImmutable
    {
        $start = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date->format('Y-m-d').' '.$startTime->format('H:i:s'));

        if (false === $start) {
            throw new UnprocessableEntityHttpException('La date ou l\'heure de la réservation est invalide.');
        }

        return $start;
    }
}
