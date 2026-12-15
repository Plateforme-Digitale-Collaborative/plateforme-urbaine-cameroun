<?php

namespace App\Services\Mailer\DiverCity;

use App\Entity\DiverCity\Booking;
use App\Services\Mailer\User\AbstractUserMailer;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Alertes internes du workflow de validation des réservations DiverCity,
 * envoyées aux adresses paramétrées sur l'espace (Coordo, Office Manager,
 * Direction). Chaque mail contient le lien direct vers la réservation dans
 * l'administration (/admin/reservations?booking={id}).
 *
 * Envoi « best-effort » : une adresse non renseignée est ignorée et un échec
 * d'envoi est journalisé sans jamais annuler l'action métier déjà enregistrée.
 */
final class BookingWorkflowMailer extends AbstractUserMailer
{
    public const RECIPIENT_COORDINATOR = 'coordinator';
    public const RECIPIENT_OFFICE_MANAGER = 'office_manager';
    public const RECIPIENT_DIRECTION = 'direction';

    public function __construct(
        MailerInterface $mailer,
        TranslatorInterface $translator,
        string $domainUrl,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($mailer, $translator, $domainUrl);
    }

    /** Nouvelle demande : l'Office Manager doit l'examiner (Coordo en copie). */
    public function sendNewRequest(Booking $booking): bool
    {
        return $this->send('new_request', $booking, [self::RECIPIENT_OFFICE_MANAGER, self::RECIPIENT_COORDINATOR]);
    }

    /** Demande transmise : la Direction doit décider (Coordo en copie). */
    public function sendForwardedToDirection(Booking $booking): bool
    {
        return $this->send('forwarded', $booking, [self::RECIPIENT_DIRECTION, self::RECIPIENT_COORDINATOR]);
    }

    /** Refus par l'Office Manager (non éligible) : information de la Coordo. */
    public function sendRefusedByOffice(Booking $booking): bool
    {
        return $this->send('refused_by_office', $booking, [self::RECIPIENT_COORDINATOR]);
    }

    /** Décision de la Direction : l'Office Manager doit notifier le visiteur. */
    public function sendDirectionDecision(Booking $booking): bool
    {
        $key = 'ACCEPTEE' === $booking->getDirectionDecision() ? 'direction_accepted' : 'direction_refused';

        return $this->send($key, $booking, [self::RECIPIENT_OFFICE_MANAGER, self::RECIPIENT_COORDINATOR]);
    }

    /** Visiteur notifié : clôture, information de la Coordo. */
    public function sendVisitorNotified(Booking $booking): bool
    {
        return $this->send('visitor_notified', $booking, [self::RECIPIENT_COORDINATOR]);
    }

    /** Demande spéciale (réservation simplifiée) acceptée d'office. */
    public function sendSpecialRequestAccepted(Booking $booking): bool
    {
        return $this->send('special_accepted', $booking, [self::RECIPIENT_COORDINATOR]);
    }

    /** Relance : délai d'examen (48h ouvrées) dépassé. */
    public function sendOfficeReminder(Booking $booking): bool
    {
        return $this->send('office_reminder', $booking, [self::RECIPIENT_OFFICE_MANAGER, self::RECIPIENT_COORDINATOR]);
    }

    /** Relance : délai de décision de la Direction (24h ouvrées) dépassé. */
    public function sendDirectionReminder(Booking $booking): bool
    {
        return $this->send('direction_reminder', $booking, [self::RECIPIENT_DIRECTION]);
    }

    /** Relance : décision de la Direction pas encore notifiée au visiteur. */
    public function sendNotifyReminder(Booking $booking): bool
    {
        return $this->send('notify_reminder', $booking, [self::RECIPIENT_OFFICE_MANAGER, self::RECIPIENT_COORDINATOR]);
    }

    public function getBookingAdminUrl(Booking $booking): string
    {
        return sprintf('%s/admin/reservations?booking=%s', rtrim($this->domainUrl, '/'), $booking->getId());
    }

    /**
     * @param string[] $recipients
     *
     * @return bool vrai si un mail a été envoyé
     */
    private function send(string $key, Booking $booking, array $recipients): bool
    {
        $addresses = $this->resolveAddresses($booking, $recipients);
        if ([] === $addresses) {
            $this->logger->warning('DiverCity : aucune adresse paramétrée pour l\'alerte "{key}" (réservation {id}).', [
                'key' => $key,
                'id' => (string) $booking->getId(),
            ]);

            return false;
        }

        $space = $booking->getSpace();
        $deadline = $booking->getWorkflowDeadline();
        $parameters = [
            'space_name' => $space?->getName() ?? '',
            'title' => $booking->getTitle() ?? '',
            'date' => $booking->getPeriodLabel(),
            'requester' => trim(sprintf('%s %s', $booking->getFirstName(), $booking->getLastName())),
            'deadline' => $deadline?->format('d/m/Y à H:i') ?? '',
            'reason' => $booking->getDirectionRefusalReason() ?? $booking->getRefusalReason() ?? '',
        ];

        try {
            $email = (new TemplatedEmail())
                ->to(...$addresses)
                ->subject($this->translator->trans(sprintf('mail.divercity.workflow.%s.subject', $key), $parameters))
                ->htmlTemplate('mail/divercity/booking_workflow.html.twig')
                ->context([
                    'booking' => $booking,
                    'content' => $this->translator->trans(sprintf('mail.divercity.workflow.%s.content', $key), $parameters),
                    'deadline' => $deadline,
                    'link' => $this->getBookingAdminUrl($booking),
                ]);

            $this->mailer->send($email);

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('DiverCity : échec d\'envoi de l\'alerte "{key}" (réservation {id}) : {message}', [
                'key' => $key,
                'id' => (string) $booking->getId(),
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @param string[] $recipients
     *
     * @return string[] adresses distinctes, non vides
     */
    private function resolveAddresses(Booking $booking, array $recipients): array
    {
        $space = $booking->getSpace();
        if (null === $space) {
            return [];
        }

        $addresses = [];
        foreach ($recipients as $recipient) {
            $address = match ($recipient) {
                self::RECIPIENT_COORDINATOR => $space->getCoordinatorEmail(),
                self::RECIPIENT_OFFICE_MANAGER => $space->getOfficeManagerEmail(),
                self::RECIPIENT_DIRECTION => $space->getDirectionEmail(),
                default => null,
            };
            if (null !== $address && '' !== $address) {
                $addresses[strtolower($address)] = $address;
            }
        }

        return array_values($addresses);
    }
}
