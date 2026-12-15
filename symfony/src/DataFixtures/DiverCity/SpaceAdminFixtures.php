<?php

namespace App\DataFixtures\DiverCity;

use App\Entity\DiverCity\Space;
use App\Entity\DiverCity\SpaceAdmin;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Désigne editor@test.com comme administrateur DiverCity de l'espace
 * principal (droit MANAGE_SPACE sur SpaceScopedVoter).
 *
 * Idempotent : rien n'est créé si l'utilisateur administre déjà l'espace.
 * Sans compte Alice, c'est le premier administrateur de la base qui est
 * désigné (cf. FixtureUserResolver).
 */
class SpaceAdminFixtures extends Fixture implements DependentFixtureInterface, FixtureGroupInterface
{
    public function __construct(private readonly FixtureUserResolver $userResolver)
    {
    }

    public function load(ObjectManager $manager): void
    {
        /** @var Space $space */
        $space = $this->getReference(SpaceFixtures::REFERENCE_MAIN_SPACE, Space::class);

        $editor = $this->userResolver->resolve($manager, 'editor@test.com');

        if (null === $editor) {
            return;
        }

        $alreadyAdmin = $manager->getRepository(SpaceAdmin::class)
            ->findOneBy(['space' => $space, 'user' => $editor]);

        if (null !== $alreadyAdmin) {
            return;
        }

        $spaceAdmin = new SpaceAdmin();
        $spaceAdmin->setSpace($space);
        $spaceAdmin->setUser($editor);

        $manager->persist($spaceAdmin);
        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            SpaceFixtures::class,
        ];
    }

    public static function getGroups(): array
    {
        return ['divercity'];
    }
}
