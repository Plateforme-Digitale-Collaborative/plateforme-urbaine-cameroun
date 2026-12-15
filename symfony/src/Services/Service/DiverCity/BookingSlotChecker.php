<?php

namespace App\Services\Service\DiverCity;

use App\Entity\DiverCity\Booking;
use App\Repository\DiverCity\BlockedPeriodRepository;
use App\Repository\DiverCity\BookingRepository;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Règles de gestion sur les créneaux (jours) d'une réservation, partagées
 * entre la soumission, la modification et la décision :
 *   - aucun jour dans le passé, et 48h de délai minimum avant le premier jour
 *   - aucun jour en conflit avec une réservation déjà acceptée
 *   - aucun jour dans une période bloquée par un admin.
 *
 * Les messages d'erreur citent la date concernée, pour que le demandeur
 * sache quel jour corriger.
 */
class BookingSlotChecker
{
    public const MINIMUM_ADVANCE_HOURS = 48;

    public function __construct(
        private readonly BookingRepository $bookingRepository,
        private readonly BlockedPeriodRepository $blockedPeriodRepository,
    ) {
    }

    public function assertNotTooSoon(Booking $booking): void
    {
        $slots = $booking->getSortedSlots();
        if ([] === $slots) {
            throw new UnprocessableEntityHttpException('Veuillez choisir au moins une date.');
        }

        $now = new \DateTimeImmutable();
        $minimum = $now->modify(sprintf('+%d hours', self::MINIMUM_ADVANCE_HOURS));

        foreach ($slots as $slot) {
            $start = $this->slotStart($slot->getDate(), $slot->getStartTime());

            if ($start < $now) {
                throw new UnprocessableEntityHttpException(sprintf('Le créneau du %s est déjà passé.', $slot->getDate()->format('d/m/Y')));
            }

            if ($start < $minimum) {
                throw new UnprocessableEntityHttpException(sprintf('Les réservations doivent être effectuées au moins %dh à l\'avance. Le créneau le plus proche disponible est le %s.', self::MINIMUM_ADVANCE_HOURS, $minimum->format('d/m/Y à H:i')));
            }
        }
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
