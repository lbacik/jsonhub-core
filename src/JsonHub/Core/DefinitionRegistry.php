<?php

declare(strict_types=1);

namespace JsonHub\Core;

use JsonHub\Contracts\Definition;
use JsonHub\Contracts\DefinitionRepository;
use JsonHub\Contracts\EntityRepository;
use JsonHub\Contracts\User;
use JsonHub\Core\Types\Definition as DefinitionValues;

class DefinitionRegistry
{
    private readonly DefinitionUpdatePreparer $updatePreparer;

    public function __construct(
        private readonly DefinitionRepository $definitionRepository,
        private readonly EntityRepository $entityRepository,
        private readonly DefinitionFactory $definitionFactory,
        private readonly JsonSchemaFactory $jsonSchemaFactory,
    ) {
        $this->updatePreparer = new DefinitionUpdatePreparer($jsonSchemaFactory);
    }

    public function getDefinition(string $definitionId): Definition|null
    {
        return $this->definitionRepository->read($definitionId);
    }

    public function getDefinitions(FilterCriteria $criteria, User|null $authenticatedUser = null): array
    {
        $this->validateFilterCriteria($criteria, $authenticatedUser);

        return $this->definitionRepository->readAll($criteria);
    }

    public function countDefinitions(FilterCriteria $criteria, User|null $authenticatedUser = null): int
    {
        $this->validateFilterCriteria($criteria, $authenticatedUser);

        return $this->definitionRepository->count($criteria);
    }

    public function addDefinition(DefinitionValues $definitionValues): Definition
    {
        return $this->definitionRepository->create($definitionValues);
    }

    public function updateDefinition(User $user, string $definitionId, array $toUpdate): Definition
    {
        $this->updatePreparer->validate($toUpdate);

        $definition = $this->definitionRepository->read($definitionId);

        if ($definition->getOwner()->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('User is not the owner of the definition');
        }

        $values = $this->definitionFactory->createDefinition($definition->toArray());
        $updatedValues = $this->updatePreparer->prepare($values, $toUpdate);

        if (
            $values->data->isEqual($updatedValues->data) === false
            && $this->entityRepository->count(new FilterCriteria(definition: $definition->getId()), true) > 0
        ) {
            throw new \InvalidArgumentException('Cant update schema - definition is used by entities');
        }

        $definition
            ->setSlug($updatedValues->slug->value)
            ->setData($updatedValues->data->getValueAsString())
            ->setParent($updatedValues->parent);

        $this->definitionRepository->update($definition);

        return $definition;
    }

    public function removeDefinition(User $user, string $definitionId): void
    {
        $definition = $this->definitionRepository->read($definitionId);

        if ($definition->getParent() === null) {
            throw new \InvalidArgumentException('Root definitions cannot be removed');
        }

        if ($definition->getOwner()->getId() !== $user->getId()) {
            throw new \InvalidArgumentException('User is not the owner of the definition');
        }

        if ($this->entityRepository->count(new FilterCriteria(definition: $definition->getId()), true) > 0) {
            throw new \InvalidArgumentException('Definition is used by entities');
        }

        $this->definitionRepository->delete($definition);
    }

    private function validateFilterCriteria(FilterCriteria $criteria, User|null $authenticatedUser): void
    {
        if ($criteria->owner && $criteria->owner !== $authenticatedUser?->getId()) {
            throw new \InvalidArgumentException('You cannot filter definitions by other users');
        }
    }
}
