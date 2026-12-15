<?php

namespace App\Services\Service\DiverCity;

/**
 * Calcul de délais en heures ouvrées : les samedis et dimanches ne comptent
 * pas. Un délai de 72h posé un jeudi à 10h00 expire donc le mardi à 10h00
 * (jeudi 10h → vendredi minuit = 38h, lundi = 24h, mardi 10h = 10h).
 *
 * Les heures des jours ouvrés comptent en entier (0h–24h) : seul le
 * week-end est exclu, comme convenu pour les délais du workflow DiverCity.
 */
final class BusinessHours
{
    /**
     * Ajoute $hours heures ouvrées à $from (les heures de week-end sont sautées).
     */
    public static function add(\DateTimeInterface $from, int $hours): \DateTimeImmutable
    {
        $cursor = \DateTimeImmutable::createFromInterface($from);
        $remaining = $hours * 3600;

        while ($remaining > 0) {
            if (self::isWeekend($cursor)) {
                // Saute directement au lundi 00:00.
                $cursor = $cursor->modify('next monday')->setTime(0, 0);
                continue;
            }

            $endOfDay = $cursor->setTime(0, 0)->modify('+1 day');
            $available = $endOfDay->getTimestamp() - $cursor->getTimestamp();

            if ($remaining <= $available) {
                return $cursor->modify(sprintf('+%d seconds', $remaining));
            }

            $remaining -= $available;
            $cursor = $endOfDay;
        }

        return $cursor;
    }

    /**
     * Vrai si le délai de $hours heures ouvrées, démarré à $from, est dépassé à $now.
     */
    public static function isOverdue(\DateTimeInterface $from, int $hours, ?\DateTimeInterface $now = null): bool
    {
        $now ??= new \DateTimeImmutable();

        return self::add($from, $hours) < $now;
    }

    public static function isWeekend(\DateTimeInterface $date): bool
    {
        return (int) $date->format('N') >= 6;
    }
}
