<?php

declare(strict_types=1);

namespace JsonHub\Core;

use JsonHub\Core\Types\Entity as EntityValues;
use JsonHub\Core\Types\Json;
use JsonHub\Core\Types\Metadata\EntityInputField;
use JsonHub\Core\Types\Slug;

final readonly class EntityUpdatePreparer
{
    public function validate(array $toUpdate): void
    {
        foreach (array_keys($toUpdate) as $key) {
            if (
                !in_array($key, [
                    EntityInputField::SLUG->value,
                    EntityInputField::DATA->value,
                    EntityInputField::PARENT->value,
                    EntityInputField::PRIVATE->value,
                ], true)
            ) {
                throw new \InvalidArgumentException("Invalid field: $key");
            }
        }
    }

    public function prepare(EntityValues $current, array $toUpdate): EntityValues
    {
        $this->validate($toUpdate);

        return $current->set(...$this->map($toUpdate));
    }

    /**
     * @return array<string, mixed>
     */
    private function map(array $toUpdate): array
    {
        return array_reduce(
            array_keys($toUpdate),
            function (array $carry, string $key) use ($toUpdate) {
                $value = $toUpdate[$key];

                return match ($key) {
                    EntityInputField::SLUG->value => array_merge(
                        $carry,
                        [EntityInputField::SLUG->value => new Slug($value)]
                    ),
                    EntityInputField::DATA->value => array_merge(
                        $carry,
                        [EntityInputField::DATA->value => new Json($value)]
                    ),
                    default => array_merge($carry, [$key => $value]),
                };
            },
            []
        );
    }
}
