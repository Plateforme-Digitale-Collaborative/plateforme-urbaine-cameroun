<?php

namespace App\DataFixtures\DiverCity;

use App\Entity\DiverCity\Status;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

class StatusFixtures extends Fixture implements FixtureGroupInterface
{
    public const STATUSES = [
        'EN_ATTENTE' => 'En attente',
        'EN_COURS_DE_TRAITEMENT' => 'En cours de traitement',
        'ACCEPTEE' => 'Acceptée',
        'REFUSEE' => 'Refusée',
        'ANNULEE' => 'Annulée',
    ];

    public function load(ObjectManager $manager): void
    {
        // Idempotent : ces statuts sont déjà insérés par la migration
        // Version20260920160000, on ne crée que ceux qui manquent.
        $repository = $manager->getRepository(Status::class);

        foreach (self::STATUSES as $code => $label) {
            if (null !== $repository->findOneBy(['code' => $code])) {
                continue;
            }

            $status = new Status();
            $status->setCode($code);
            $status->setLabel($label);
            $manager->persist($status);
        }

        $manager->flush();
    }

    public static function getGroups(): array
    {
        return ['divercity'];
    }
}
