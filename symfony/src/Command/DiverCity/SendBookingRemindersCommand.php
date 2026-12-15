<?php

namespace App\Command\DiverCity;

use App\Entity\DiverCity\Booking;
use App\Repository\DiverCity\BookingRepository;
use App\Services\Mailer\DiverCity\BookingWorkflowMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Relance par mail les demandes de réservation dont le délai de l'étape en
 * cours est dépassé (heures ouvrées, hors week-end) :
 *   - examen par l'Office Manager (48h)       → Office Manager + Coordo
 *   - décision de la Direction (24h)          → Direction
 *   - notification du visiteur (24h)          → Office Manager + Coordo.
 *
 * Au plus une relance toutes les 24h par demande et par étape. Les demandes
 * dont le dernier jour est passé ne sont plus relancées.
 *
 * À planifier toutes les heures sur le serveur (cron), par exemple :
 *   0 * * * * cd /srv/puc_prod && docker compose exec -T frankenphp php bin/console divercity:bookings:send-reminders
 */
#[AsCommand(
    name: 'divercity:bookings:send-reminders',
    description: 'Relance par mail les demandes de réservation DiverCity dont le délai de traitement est dépassé.',
)]
class SendBookingRemindersCommand extends Command
{
    /** Intervalle minimum entre deux relances d'une même étape. */
    private const REMINDER_INTERVAL = 'PT24H';

    public function __construct(
        private readonly BookingRepository $bookingRepository,
        private readonly BookingWorkflowMailer $workflowMailer,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Liste les relances sans envoyer de mail.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $now = new \DateTimeImmutable();
        $sent = 0;

        foreach ($this->bookingRepository->findInValidationWorkflow($now) as $booking) {
            $step = $booking->getWorkflowStep();
            $deadline = $booking->getWorkflowDeadline();
            if (null === $step || null === $deadline || $deadline >= $now) {
                continue;
            }

            $lastReminder = match ($step) {
                Booking::STEP_OFFICE_REVIEW => $booking->getOfficeReminderSentAt(),
                Booking::STEP_DIRECTION_DECISION => $booking->getDirectionReminderSentAt(),
                default => $booking->getNotifyReminderSentAt(),
            };
            if (null !== $lastReminder
                && \DateTimeImmutable::createFromInterface($lastReminder)->add(new \DateInterval(self::REMINDER_INTERVAL)) > $now) {
                continue;
            }

            $io->writeln(sprintf(
                '%s « %s » (%s) : étape %s, échéance %s',
                $dryRun ? '[dry-run]' : 'Relance',
                $booking->getTitle(),
                $booking->getPeriodLabel(),
                $step,
                $deadline->format('d/m/Y H:i'),
            ));

            if ($dryRun) {
                continue;
            }

            $sentOk = match ($step) {
                Booking::STEP_OFFICE_REVIEW => $this->workflowMailer->sendOfficeReminder($booking),
                Booking::STEP_DIRECTION_DECISION => $this->workflowMailer->sendDirectionReminder($booking),
                default => $this->workflowMailer->sendNotifyReminder($booking),
            };

            if (!$sentOk) {
                $io->warning('Relance non envoyée (adresse non paramétrée sur l\'espace ou échec d\'envoi, voir les logs).');
                continue;
            }

            $reminderAt = \DateTime::createFromImmutable($now);
            match ($step) {
                Booking::STEP_OFFICE_REVIEW => $booking->setOfficeReminderSentAt($reminderAt),
                Booking::STEP_DIRECTION_DECISION => $booking->setDirectionReminderSentAt($reminderAt),
                default => $booking->setNotifyReminderSentAt($reminderAt),
            };
            ++$sent;
        }

        if (!$dryRun) {
            $this->entityManager->flush();
        }

        $io->success(sprintf('%d relance(s) %s.', $sent, $dryRun ? 'à envoyer' : 'envoyée(s)'));

        return Command::SUCCESS;
    }
}
