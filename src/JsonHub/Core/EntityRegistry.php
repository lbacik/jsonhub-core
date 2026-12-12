<?php

declare(strict_types=1);

namespace JsonHub\Core;

use JsonHub\Contracts\Entity;
use JsonHub\Contracts\EntityRepository;
use JsonHub\Contracts\User;
use JsonHub\Core\Types\Entity as EntityValues;

class EntityRegistry
{
    private readonly EntityUpdatePreparer $updatePreparer;

    public function __construct(
        private readonly EntityRepository $entityRepository,
        private readonly EntityFactory $entityFactory,
    ) {
        $this->updatePreparer = new EntityUpdatePreparer();
    }

    public function getEntity(string $entityId, User|null $authenticatedUser = null): Entity|null
    {
        $entity = $this->entityRepository->read($entityId);

        if (
            $entity
            && $entity->isPrivate()
            && (!$authenticatedUser || $authenticatedUser->getId() !== $entity->getOwner()->getId())
        ) {
            throw new \InvalidArgumentException('Entity is private');
        }

        return $entity;
    }

    public function getEntities(FilterCriteria $criteria, User|null $authenticatedUser = null): array
    {
        $this->validateFilterCriteria($criteria, $authenticatedUser);

        return $this->entityRepository->readAll($criteria, $authenticatedUser?->isSystemUser() ?? false);
    }

    public function countEntities(FilterCriteria $criteria, User|null $authenticatedUser = null): int
    {
        $this->validateFilterCriteria($criteria, $authenticatedUser);

        return $this->entityRepository->count($criteria, $authenticatedUser?->isSystemUser() ?? false);
    }

    public function addEntity(EntityValues $entityValues): Entity
    {
        return $this->entityRepository->create($entityValues);
    }

    public function updateEntity(User $user, string $entityId, array $toUpdate): Entity
    {
        $this->updatePreparer->validate($toUpdate);
        $entity = $this->entityRepository->read($entityId);

        if ($entity->getOwner()->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('User is not the owner of the entity');
        }

        $values = $this->entityFactory->createEntity($entity->toArray());
        $updatedValues = $this->updatePreparer->prepare($values, $toUpdate);

        $entity
            ->setSlug($updatedValues->slug->value)
            ->setData($updatedValues->data->value)
            ->setParent($updatedValues->parent)
            ->setPrivate($updatedValues->private);

        $this->entityRepository->update($entity);

        return $entity;
    }

    public function removeEntity(User $user, string $entityId): void
    {
        $entity = $this->entityRepository->read($entityId);

        if ($entity->getOwner()->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('User is not the owner of the entity');
        }

        if ($this->entityRepository->countChildren($entity) > 0) {
            throw new \InvalidArgumentException('Entity has children');
        }

        $this->entityRepository->delete($entity);
    }

    private function validateFilterCriteria(FilterCriteria $criteria, User|null $authenticatedUser): void
    {
        if ($criteria->private && !$authenticatedUser) {
            throw new \InvalidArgumentException('You have to be authenticated to get private entities');
        }

        if ($criteria->owner && $criteria->owner !== $authenticatedUser?->getId()) {
            throw new \InvalidArgumentException('You cannot filter entities by other users');
        }
    }
}
