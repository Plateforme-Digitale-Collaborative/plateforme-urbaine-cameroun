<?php

namespace App\DataFixtures\DiverCity;

use App\Entity\User\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Résout les utilisateurs utilisés par les fixtures DiverCity.
 *
 * Les fixtures visent en priorité les comptes de test Alice
 * (admin@test.com, editor@test.com, lambda@test.com). Sur une base qui
 * contient des données réelles, ces comptes n'existent pas : on se rabat
 * alors sur le premier administrateur (ROLE_ADMIN) trouvé, puis sur le
 * premier utilisateur. Aucun compte n'est créé par les fixtures DiverCity.
 */
class FixtureUserResolver
{
    /**
     * On garde l'identifiant et non l'entité : le chargeur de fixtures vide
     * l'EntityManager entre deux fixtures, l'entité serait alors détachée.
     */
    private int|string|null $fallbackId = null;
    private bool $fallbackResolved = false;

    public function resolve(ObjectManager $manager, string $email): ?User
    {
        return $manager->getRepository(User::class)->findOneBy(['email' => $email])
            ?? $this->fallback($manager);
    }

    private function fallback(ObjectManager $manager): ?User
    {
        $repository = $manager->getRepository(User::class);

        if (!$this->fallbackResolved) {
            $this->fallbackResolved = true;

            if ($manager instanceof EntityManagerInterface) {
                $id = $manager->getConnection()->fetchOne(
                    'SELECT id FROM "user" WHERE roles::text LIKE :role ORDER BY id ASC LIMIT 1',
                    ['role' => '%"ROLE_ADMIN"%']
                );
                $this->fallbackId = false === $id ? null : $id;
            }

            $this->fallbackId ??= $repository->findOneBy([], ['id' => 'ASC'])?->getId();
        }

        return null === $this->fallbackId ? null : $repository->find($this->fallbackId);
    }
}
