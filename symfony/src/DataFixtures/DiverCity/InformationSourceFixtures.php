<?php

namespace App\DataFixtures\DiverCity;

use App\Entity\DiverCity\InformationSource;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

class InformationSourceFixtures extends Fixture implements FixtureGroupInterface
{
    public const SOURCES = [
        'Bouche-à-oreille',
        'Réseau des acteurs de la plateforme Urbaine',
        'Recommandation',
        'Réseaux sociaux',
    ];

    public function load(ObjectManager $manager): void
    {
        // Idempotent : ces sources sont déjà insérées par la migration
        // Version20260920160000, on ne crée que celles qui manquent.
        $repository = $manager->getRepository(InformationSource::class);

        foreach (self::SOURCES as $label) {
            if (null !== $repository->findOneBy(['label' => $label])) {
                continue;
            }

            $informationSource = new InformationSource();
            $informationSource->setLabel($label);
            $manager->persist($informationSource);
        }

        $manager->flush();
    }

    public static function getGroups(): array
    {
        return ['divercity'];
    }
}
