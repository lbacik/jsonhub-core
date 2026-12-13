<?php

declare(strict_types=1);

namespace JsonHub\Core\SchemaPolicy\Internal;

use JsonHub\Core\SchemaPolicy\SchemaDocument;
use JsonHub\Core\SchemaPolicy\SchemaViolation;
use JsonHub\Core\SchemaPolicy\SchemaViolationCode;
use JsonHub\Core\SchemaPolicy\SchemaViolations;
use JsonHub\Core\Types\Json;

/**
 * Shared internal analysis for schema policy decisions.
 *
 * Owns one document per decision and the single rank / guard / sequence
 * ordering implementation. Both the safety check and the publication policy
 * observe behaviour only through their existing decision interfaces.
 *
 * @internal
 */
final class SchemaAnalysis
{
    public readonly SchemaDocument $document;

    /** @var list<array{int, int, int, SchemaViolation}> */
    private array $found = [];

    public function __construct(Json $schema)
    {
        $this->document = new SchemaDocument($schema);
    }

    public function add(SchemaViolation $violation): void
    {
        $this->found[] = [
            $this->document->ranks[$violation->pointer] ?? PHP_INT_MAX,
            self::guardFor($violation->code),
            count($this->found),
            $violation,
        ];
    }

    /**
     * Collect the safety subset: non-object root, depth limit, base-URI
     * identifiers, reference resolvability and non-consuming reference cycles.
     */
    public function collectSafetyViolations(): void
    {
        if (!is_object($this->document->root)) {
            $this->add(
                new SchemaViolation(
                    SchemaViolationCode::InvalidKeywordValue,
                    '',
                    'Schema root must be an object.',
                ),
            );
        }

        foreach ($this->document->depthViolations as $violation) {
            $this->add($violation);
        }

        foreach ($this->document->schemaNodes as [$pointer, $node]) {
            foreach (['id', '$id'] as $keyword) {
                if (property_exists($node, $keyword) && is_string($node->{$keyword})) {
                    $this->add(
                        new SchemaViolation(
                            SchemaViolationCode::UnsupportedIdentifier,
                            $pointer . '/' . $keyword,
                            'Identifier keyword "' . $keyword . '" is not supported.',
                        ),
                    );
                }
            }

            if (property_exists($node, '$ref') && is_string($node->{'$ref'})) {
                [$code] = $this->document->dereference($node->{'$ref'});
                if ($code !== null) {
                    $this->add(
                        new SchemaViolation($code, $pointer . '/$ref', self::referenceMessage($code)),
                    );
                }
            }
        }

        foreach ($this->document->referenceCycles() as $violation) {
            $this->add($violation);
        }
    }

    /**
     * Drop a generic root library failure when a more specific violation is present.
     */
    public function suppressGenericRootInvalidSchema(): void
    {
        $hasSpecific = false;
        foreach ($this->found as [, , , $violation]) {
            if ($violation->code !== SchemaViolationCode::InvalidSchema || $violation->pointer !== '') {
                $hasSpecific = true;

                break;
            }
        }

        if ($hasSpecific) {
            $this->found = array_values(array_filter(
                $this->found,
                static fn (array $entry): bool =>
                    $entry[3]->code !== SchemaViolationCode::InvalidSchema || $entry[3]->pointer !== '',
            ));
        }
    }

    public function isEmpty(): bool
    {
        return $this->found === [];
    }

    public function toViolations(): SchemaViolations
    {
        $found = $this->found;
        usort(
            $found,
            static fn (array $left, array $right): int =>
                [$left[0], $left[1], $left[2]] <=> [$right[0], $right[1], $right[2]],
        );

        return new SchemaViolations(array_map(static fn (array $entry): SchemaViolation => $entry[3], $found));
    }

    private static function guardFor(SchemaViolationCode $code): int
    {
        return match ($code) {
            SchemaViolationCode::SchemaTooDeep => 0,
            SchemaViolationCode::InvalidKeywordValue => 1,
            SchemaViolationCode::UnsupportedIdentifier => 2,
            SchemaViolationCode::ExternalReference => 3,
            SchemaViolationCode::UnsupportedReference => 4,
            SchemaViolationCode::UnresolvedReference => 5,
            SchemaViolationCode::ReferenceCycle => 6,
            SchemaViolationCode::UnsupportedDialect => 7,
            SchemaViolationCode::UnsupportedKeyword => 8,
            SchemaViolationCode::InvalidPattern => 9,
            SchemaViolationCode::InvalidSchema => 10,
        };
    }

    private static function referenceMessage(SchemaViolationCode $code): string
    {
        return match ($code) {
            SchemaViolationCode::ExternalReference =>
                'External references are not supported; only local "#" references are allowed.',
            SchemaViolationCode::UnsupportedReference =>
                'Fragment references must be JSON Pointers ("#" or "#/...").',
            SchemaViolationCode::UnresolvedReference => 'Reference target does not exist.',
            default => 'Invalid reference.',
        };
    }
}
