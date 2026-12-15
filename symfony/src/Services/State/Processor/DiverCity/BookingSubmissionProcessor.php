<?php

namespace App\Services\State\Processor\DiverCity;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\DiverCity\Booking;
use App\Entity\DiverCity\Notification;
use App\Repository\DiverCity\StatusRepository;
use App\Security\Voter\DiverCity\SpaceScopedVoter;
use App\Services\Service\DiverCity\BookingSlotChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Traite la soumission d'une nouvelle demande de réservation (POST /divercity/bookings).
 *
 *   - le demandeur doit être un utilisateur connecté (pas de compte = pas de réservation)
 *   - la réservation couvre un ou plusieurs jours (un créneau par jour, cf. BookingSlot)
 *   - aucun jour ne doit être dans le passé, et le premier au moins 48h à l'avance
 *   - aucun jour ne doit être déjà occupé par une réservation acceptée
 *   - aucun jour ne doit tomber dans une période bloquée par un admin
 *   - le nombre de participants ne doit pas dépasser la capacité de l'espace
 *   - le type d'évènement / activité est obligatoire
 *   - un ordre du jour et un document ressource sont obligatoires, sauf pour une
 *     réservation simplifiée (réservée aux administrateurs de l'espace)
 *   - le statut initial est toujours "En attente"
 *   - une notification de soumission est envoyée au demandeur (mail / WhatsApp)
 */
class BookingSubmissionProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private Security $security,
        private BookingSlotChecker $slotChecker,
        private StatusRepository $statusRepository,
        private EntityManagerInterface $entityManager,
        // TODO: brancher ici ton service d'envoi réel (mailer Symfony et/ou client WhatsApp Business API).
        // private NotificationDispatcherInterface $notificationDispatcher,
    ) {
    }

    /**
     * @param Booking $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        // 1. Le demandeur est l'utilisateur connecté, jamais saisi par le front.
        $currentUser = $this->security->getUser();
        if (!$currentUser instanceof \App\Entity\User\User) {
            throw new UnprocessableEntityHttpException('Vous devez être connecté pour effectuer une réservation.');
        }
        $data->setUser($currentUser);

        $space = $data->getSpace();
        if (null === $space) {
            throw new UnprocessableEntityHttpException('L\'espace à réserver est obligatoire.');
        }

        // 1 bis. Réservation simplifiée : réservée aux administrateurs de l'espace
        //        (ROLE_ADMIN ou SpaceAdmin de cet espace).
        if ($data->isSimplified() && !$this->security->isGranted(SpaceScopedVoter::MANAGE_SPACE, $space)) {
            throw new AccessDeniedHttpException('Seul un administrateur de l\'espace peut saisir une réservation simplifiée.');
        }

        // 1 ter. Le type d'évènement / activité est obligatoire, réservation simplifiée ou non.
        if (null === $data->getEventActivityType()) {
            throw new UnprocessableEntityHttpException('Le type d\'évènement / activité est obligatoire.');
        }

        // 2. Chaque jour demandé doit être dans le futur, avec 48h de délai
        //    minimum, libre de toute réservation acceptée et hors période bloquée.
        $data->refreshScheduleSummary();
        $this->slotChecker->assertNotTooSoon($data);
        $this->slotChecker->assertNoConflict($data);
        $this->slotChecker->assertNotBlocked($data);

        // 5. Vérifie que le nombre de participants respecte la capacité de l'espace.
        if ($data->getParticipantCount() > $space->getMaxCapacity()) {
            throw new UnprocessableEntityHttpException(sprintf('Le nombre de participants (%d) dépasse la capacité maximale de l\'espace (%d).', $data->getParticipantCount(), $space->getMaxCapacity()));
        }

        // 6. Statut initial obligatoire : "En attente".
        $pendingStatus = $this->statusRepository->findOneBy(['code' => 'EN_ATTENTE']);
        if (null === $pendingStatus) {
            throw new \RuntimeException('Le statut "EN_ATTENTE" est introuvable en base. Vérifiez le seed de la table divercity.status.');
        }
        $data->setStatus($pendingStatus);

        // 7. Persistance de la réservation + notification dans une seule transaction,
        //    pour garantir qu'aucune réservation "orpheline" (sans notification) n'existe en base
        //    si une étape échoue après l'autre.
        return $this->entityManager->wrapInTransaction(function () use ($data, $operation, $uriVariables, $context, $space, $currentUser) {
            /** @var Booking $booking */
            $booking = $this->persistProcessor->process($data, $operation, $uriVariables, $context);

            $notification = new Notification();
            $notification->setBooking($booking);
            $notification->setUser($currentUser);
            $notification->setType(Notification::TYPE_SUBMISSION);
            $notification->setContent(sprintf(
                'Votre demande de réservation pour "%s" %s a bien été enregistrée. Elle est en attente de traitement.',
                $space->getName(),
                $data->getPeriodLabel(),
            ));

            // 8. Envoi réel de la notification (mail et/ou WhatsApp).
            //    IMPORTANT : sentAt ne doit être rempli QUE si l'envoi a effectivement réussi.
            //    Tant que le vrai service d'envoi n'est pas branché ici, on horodate à la
            //    persistance pour ne pas bloquer la colonne NOT NULL — à remplacer dès que
            //    le dispatcher réel est disponible (voir TODO dans le constructeur).
            $notification->setSentAt(new \DateTimeImmutable());

            $this->entityManager->persist($notification);
            $this->entityManager->flush();

            return $booking;
        });
    }
}
