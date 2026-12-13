<?php

declare(strict_types=1);

namespace JsonHub\Core;

use JsonHub\Core\Types\Definition as DefinitionValues;
use JsonHub\Core\Types\Metadata\DefinitionInputField;
use JsonHub\Core\Types\Slug;

final readonly class DefinitionUpdatePreparer
{
    public function __construct(
        private JsonSchemaFactory $jsonSchemaFactory,
    ) {
    }

    public function validate(array $toUpdate): void
    {
        foreach (array_keys($toUpdate) as $key) {
            if (
                !in_array($key, [
                    DefinitionInputField::SLUG->value,
                    DefinitionInputField::DATA->value,
                    DefinitionInputField::PARENT->value,
                ], true)
            ) {
                throw new \InvalidArgumentException("Invalid field: $key");
            }
        }
    }

    public function prepare(DefinitionValues $current, array $toUpdate): DefinitionValues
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
                    DefinitionInputField::SLUG->value => array_merge(
                        $carry,
                        [DefinitionInputField::SLUG->value => new Slug($value)]
                    ),
                    DefinitionInputField::DATA->value => array_merge(
                        $carry,
                        [DefinitionInputField::DATA->value => $this->jsonSchemaFactory->createJsonSchema($value)]
                    ),
                    default => array_merge($carry, [$key => $value]),
                };
            },
            []
        );
    }
}
