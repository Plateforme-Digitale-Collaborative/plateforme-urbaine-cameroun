<?php

namespace App\Controller\DiverCity;

use App\Entity\DiverCity\BlockedPeriod;
use App\Repository\DiverCity\BlockedPeriodRepository;
use App\Repository\DiverCity\BookingRepository;
use App\Repository\DiverCity\SpaceRepository;
use App\Security\Voter\DiverCity\SpaceScopedVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Blocage d'une plage de dates en une seule fois
 * (POST /api/divercity/blocked-periods/batch).
 *
 * Corps JSON :
 *   space       IRI (/api/spaces/{id}) ou identifiant de l'espace
 *   startDate   YYYY-MM-DD
 *   endDate     YYYY-MM-DD (facultatif : même jour que startDate)
 *   weekdays    jours de la semaine retenus, 1 = lundi ... 7 = dimanche
 *               (facultatif : tous les jours de la plage)
 *   startTime   HH:MM
 *   endTime     HH:MM
 *   reason      motif (facultatif)
 *   dryRun      true : calcule seulement l'aperçu, sans rien enregistrer
 *
 * Les dates déjà occupées par une réservation acceptée, ou déjà bloquées sur
 * ce créneau, sont ignorées et listées dans la réponse. Les périodes créées
 * forment une série (recurrenceGroupId) que l'on peut débloquer d'un coup.
 * Tout est enregistré dans une seule transaction.
 */
class BlockedPeriodBatchController extends AbstractController
{
    /** Longueur maximale d'une plage, en jours. */
    public const MAX_RANGE_DAYS = 366;

    public function __construct(
        private readonly SpaceRepository $spaceRepository,
        private readonly BookingRepository $bookingRepository,
        private readonly BlockedPeriodRepository $blockedPeriodRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/api/divercity/blocked-periods/batch', name: 'divercity_blocked_periods_batch', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            throw new UnprocessableEntityHttpException('Corps de requête JSON invalide.');
        }

        $spaceId = basename((string) ($payload['space'] ?? ''));
        $space = Uuid::isValid($spaceId) ? $this->spaceRepository->find($spaceId) : null;
        if (null === $space) {
            throw $this->createNotFoundException('Espace introuvable.');
        }
        $this->denyAccessUnlessGranted(SpaceScopedVoter::MANAGE_SPACE, $space);

        $startDate = $this->parseDate($payload['startDate'] ?? null, 'La date de début est invalide.');
        $endDate = isset($payload['endDate']) && '' !== $payload['endDate']
            ? $this->parseDate($payload['endDate'], 'La date de fin est invalide.')
            : $startDate;
        if ($endDate < $startDate) {
            throw new UnprocessableEntityHttpException('La date de fin doit être après la date de début.');
        }
        if ($startDate->diff($endDate)->days >= self::MAX_RANGE_DAYS) {
            throw new UnprocessableEntityHttpException(sprintf('La plage ne peut pas dépasser %d jours.', self::MAX_RANGE_DAYS));
        }

        $startTime = $this->parseTime($payload['startTime'] ?? null, 'L\'heure de début est invalide.');
        $endTime = $this->parseTime($payload['endTime'] ?? null, 'L\'heure de fin est invalide.');
        if ($endTime <= $startTime) {
            throw new UnprocessableEntityHttpException('L\'heure de fin doit être après l\'heure de début.');
        }

        $weekdays = array_values(array_unique(array_map('intval', (array) ($payload['weekdays'] ?? []))));
        $weekdays = array_values(array_filter($weekdays, static fn (int $day): bool => $day >= 1 && $day <= 7));
        if ([] === $weekdays) {
            $weekdays = [1, 2, 3, 4, 5, 6, 7];
        }

        $reason = isset($payload['reason']) ? trim((string) $payload['reason']) : '';
        $reason = '' === $reason ? null : mb_substr($reason, 0, 255);
        $dryRun = (bool) ($payload['dryRun'] ?? false);

        $dates = [];
        $skipped = [];
        for ($day = $startDate; $day <= $endDate; $day = $day->modify('+1 day')) {
            if (!in_array((int) $day->format('N'), $weekdays, true)) {
                continue;
            }
            if ($this->bookingRepository->hasConflictingBooking($space, $day, $startTime, $endTime)) {
                $skipped[] = ['date' => $day->format('Y-m-d'), 'reason' => 'booking'];
                continue;
            }
            if ($this->blockedPeriodRepository->isPeriodBlocked($space, $day, $startTime, $endTime)) {
                $skipped[] = ['date' => $day->format('Y-m-d'), 'reason' => 'already_blocked'];
                continue;
            }
            $dates[] = $day;
        }

        $response = [
            'dates' => array_map(static fn (\DateTimeImmutable $d): string => $d->format('Y-m-d'), $dates),
            'skipped' => $skipped,
            'created' => 0,
            'recurrenceGroupId' => null,
        ];

        if ($dryRun || [] === $dates) {
            return $this->json($response);
        }

        // Une seule date : période simple ; plusieurs : une série.
        $groupId = count($dates) > 1 ? Uuid::v4()->toRfc4122() : null;

        $this->entityManager->wrapInTransaction(function () use ($dates, $space, $startTime, $endTime, $reason, $groupId): void {
            foreach ($dates as $day) {
                $period = (new BlockedPeriod())
                    ->setSpace($space)
                    ->setDate(\DateTime::createFromImmutable($day))
                    ->setStartTime(\DateTime::createFromImmutable($startTime))
                    ->setEndTime(\DateTime::createFromImmutable($endTime))
                    ->setReason($reason)
                    ->setRecurrenceGroupId($groupId);
                $this->entityManager->persist($period);
            }
            $this->entityManager->flush();
        });

        $response['created'] = count($dates);
        $response['recurrenceGroupId'] = $groupId;

        return $this->json($response, 201);
    }

    private function parseDate(mixed $value, string $error): \DateTimeImmutable
    {
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if (false === $date || $date->format('Y-m-d') !== $value) {
            throw new UnprocessableEntityHttpException($error);
        }

        return $date;
    }

    private function parseTime(mixed $value, string $error): \DateTimeImmutable
    {
        $time = is_string($value) ? \DateTimeImmutable::createFromFormat('!H:i', $value) : false;
        if (false === $time || $time->format('H:i') !== $value) {
            throw new UnprocessableEntityHttpException($error);
        }

        return $time;
    }
}
