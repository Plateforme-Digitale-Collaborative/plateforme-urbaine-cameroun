<?php

namespace App\Services\State\Processor\DiverCity;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\DiverCity\Booking;
use App\Entity\DiverCity\Notification;
use App\Entity\DiverCity\Status;
use App\Entity\User\User;
use App\Repository\DiverCity\StatusRepository;
use App\Services\Mailer\DiverCity\BookingAcceptedMailer;
use App\Services\Mailer\DiverCity\BookingRejectedMailer;
use App\Services\Mailer\DiverCity\BookingWorkflowMailer;
use App\Services\Service\DiverCity\BookingSlotChecker;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Workflow de validation d'une demande de réservation :
 *
 *   1. office-review (Office Manager ou Coordo), sur une demande EN_ATTENTE :
 *      - « refuse » : demande non éligible, motif obligatoire. Statut REFUSEE,
 *        le visiteur est notifié immédiatement, la Coordo est informée.
 *      - « forward » : demande éligible, transmise à la Direction. Statut
 *        EN_COURS_DE_TRAITEMENT, la Direction (et la Coordo) reçoivent un mail.
 *   2. direction-decision (Direction), sur une demande transmise :
 *      - « accept » ou « refuse » (motif obligatoire). Le statut reste
 *        EN_COURS_DE_TRAITEMENT : la décision est conservée à part et le
 *        visiteur ne la voit pas encore. L'Office Manager et la Coordo sont alertés.
 *   3. notify-visitor (Office Manager ou Coordo), après la décision :
 *      la décision devient le statut final (ACCEPTEE / REFUSEE), le visiteur
 *      reçoit le mail de décision et la Coordo est informée.
 *
 * Chaque étape vérifie l'état ACTUEL en base, pour empêcher une double action
 * (deux gestionnaires sur la même demande, double clic...). Les mails sont
 * envoyés après l'enregistrement et ne peuvent jamais l'annuler.
 */
class BookingWorkflowProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private Security $security,
        private StatusRepository $statusRepository,
        private BookingSlotChecker $slotChecker,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private BookingWorkflowMailer $workflowMailer,
        private BookingAcceptedMailer $bookingAcceptedMailer,
        private BookingRejectedMailer $bookingRejectedMailer,
    ) {
    }

    /**
     * @param Booking $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new UnprocessableEntityHttpException('Vous devez être connecté pour traiter une réservation.');
        }

        $action = $data->getWorkflowAction();
        $reason = null === $data->getWorkflowReason() ? null : trim($data->getWorkflowReason());
        $reason = '' === $reason ? null : $reason;

        $afterSave = match ($operation->getName()) {
            Booking::OPERATION_OFFICE_REVIEW => $this->officeReview($data, $user, $action, $reason),
            Booking::OPERATION_DIRECTION_DECISION => $this->directionDecision($data, $user, $action, $reason),
            Booking::OPERATION_NOTIFY_VISITOR => $this->notifyVisitor($data, $user),
            default => throw new \LogicException(sprintf('Opération de workflow inconnue : %s', $operation->getName())),
        };

        /** @var Booking $booking */
        $booking = $this->persistProcessor->process($data, $operation, $uriVariables, $context);

        try {
            $afterSave($booking);
        } catch (\Throwable $e) {
            $this->logger->error('DiverCity : échec des notifications du workflow pour la réservation {id} : {message}', [
                'id' => (string) $booking->getId(),
                'message' => $e->getMessage(),
            ]);
        }

        return $booking;
    }

    /**
     * @return callable(Booking): void
     */
    private function officeReview(Booking $booking, User $user, ?string $action, ?string $reason): callable
    {
        $this->assertCurrentStep($booking, Booking::STEP_OFFICE_REVIEW);

        if (Booking::ACTION_REFUSE === $action) {
            if (null === $reason) {
                throw new UnprocessableEntityHttpException('Un motif est obligatoire en cas de refus.');
            }

            $booking->setStatus($this->status('REFUSEE'));
            $booking->setRefusalReason($reason);
            $booking->setProcessingUser($user);
            $booking->setProcessedAt(new \DateTime());

            return function (Booking $booking): void {
                $this->notifyRequester($booking, false);
                $this->workflowMailer->sendRefusedByOffice($booking);
            };
        }

        if (Booking::ACTION_FORWARD !== $action) {
            throw new UnprocessableEntityHttpException('Action invalide : "forward" (transmettre à la Direction) ou "refuse" attendu.');
        }

        $booking->setStatus($this->status('EN_COURS_DE_TRAITEMENT'));
        $booking->markForwarded($user, new \DateTime());

        return function (Booking $booking): void {
            $this->workflowMailer->sendForwardedToDirection($booking);
        };
    }

    /**
     * @return callable(Booking): void
     */
    private function directionDecision(Booking $booking, User $user, ?string $action, ?string $reason): callable
    {
        $this->assertCurrentStep($booking, Booking::STEP_DIRECTION_DECISION);

        if (Booking::ACTION_ACCEPT === $action) {
            // Un autre créneau a pu être accepté entre-temps.
            $this->slotChecker->assertNoConflict($booking, excludeItself: true);
            $booking->setDirectionDecision('ACCEPTEE', null, $user, new \DateTime());
        } elseif (Booking::ACTION_REFUSE === $action) {
            if (null === $reason) {
                throw new UnprocessableEntityHttpException('Un motif est obligatoire en cas de refus.');
            }
            $booking->setDirectionDecision('REFUSEE', $reason, $user, new \DateTime());
        } else {
            throw new UnprocessableEntityHttpException('Action invalide : "accept" ou "refuse" attendu.');
        }

        return function (Booking $booking): void {
            $this->workflowMailer->sendDirectionDecision($booking);
        };
    }

    /**
     * @return callable(Booking): void
     */
    private function notifyVisitor(Booking $booking, User $user): callable
    {
        $this->assertCurrentStep($booking, Booking::STEP_VISITOR_NOTIFICATION);

        $accepted = 'ACCEPTEE' === $booking->getDirectionDecision();
        if ($accepted) {
            $this->slotChecker->assertNoConflict($booking, excludeItself: true);
        } else {
            $booking->setRefusalReason($booking->getDirectionRefusalReason());
        }

        $booking->setStatus($this->status($accepted ? 'ACCEPTEE' : 'REFUSEE'));
        $booking->setProcessingUser($user);
        $booking->setProcessedAt(new \DateTime());

        return function (Booking $booking) use ($accepted): void {
            $this->notifyRequester($booking, $accepted);
            $this->workflowMailer->sendVisitorNotified($booking);
        };
    }

    /**
     * Notification in-app + mail de décision au visiteur.
     */
    private function notifyRequester(Booking $booking, bool $accepted): void
    {
        $notification = new Notification();
        $notification->setBooking($booking);
        $notification->setUser($booking->getUser());
        $notification->setType(Notification::TYPE_DECISION);
        $notification->setSentAt(new \DateTime());
        $notification->setContent($accepted
            ? sprintf('Votre réservation pour "%s" %s a été acceptée.', $booking->getSpace()->getName(), $booking->getPeriodLabel())
            : sprintf('Votre réservation pour "%s" %s a été refusée. Motif : %s', $booking->getSpace()->getName(), $booking->getPeriodLabel(), $booking->getRefusalReason())
        );
        $this->entityManager->persist($notification);
        $this->entityManager->flush();

        if ($accepted) {
            $this->bookingAcceptedMailer->send($booking);
        } else {
            $this->bookingRejectedMailer->send($booking);
        }
    }

    /**
     * Vérifie l'étape à partir de l'état en base (et non de l'objet en mémoire).
     */
    private function assertCurrentStep(Booking $booking, string $expectedStep): void
    {
        $this->entityManager->refresh($booking);

        $order = [Booking::STEP_OFFICE_REVIEW => 1, Booking::STEP_DIRECTION_DECISION => 2, Booking::STEP_VISITOR_NOTIFICATION => 3];
        $current = $booking->getWorkflowStep();
        if ($current === $expectedStep) {
            return;
        }

        if (null === $current) {
            throw new UnprocessableEntityHttpException('Cette demande a déjà été traitée.');
        }

        if ($order[$current] < $order[$expectedStep]) {
            throw new UnprocessableEntityHttpException(match ($current) {
                Booking::STEP_OFFICE_REVIEW => 'Cette demande n\'a pas encore été examinée par l\'Office Manager.', default => 'La Direction n\'a pas encore rendu sa décision sur cette demande.',
            });
        }

        throw new UnprocessableEntityHttpException(match ($expectedStep) {
            Booking::STEP_OFFICE_REVIEW => 'Cette demande a déjà été examinée.', default => 'La Direction a déjà rendu sa décision sur cette demande.',
        });
    }

    private function status(string $code): Status
    {
        $status = $this->statusRepository->findOneBy(['code' => $code]);
        if (null === $status) {
            throw new \RuntimeException(sprintf('Le statut "%s" est introuvable en base.', $code));
        }

        return $status;
    }
}
