<?php

declare(strict_types=1);

namespace JsonHub\Core\SchemaPolicy;

use JsonHub\Contracts\SchemaLibraryCheck;
use JsonHub\Core\SchemaPolicy\Internal\SchemaAnalysis;
use JsonHub\Core\Types\Json;
use Throwable;

/**
 * The full set of rules a schema must pass before a draft-04 revision may be
 * created from it: the safety check, dialect detection, the later-dialect
 * keyword rule and the library-specific checks.
 *
 * Pure: no I/O. The library check is skipped when the safety check fails.
 */
final class SchemaPublicationPolicy
{
    private const DRAFT_04_SCHEMA_ID = 'http://json-schema.org/draft-04/schema#';
    private const DRAFT_04_SCHEMA_ID_WITHOUT_HASH = 'http://json-schema.org/draft-04/schema';

    /** @var list<string> */
    private const LATER_DIALECT_KEYWORDS = [
        'if',
        'then',
        'else',
        'unevaluatedProperties',
        'unevaluatedItems',
        'dependentRequired',
        'dependentSchemas',
        'prefixItems',
        '$dynamicRef',
        '$dynamicAnchor',
        '$recursiveRef',
        '$recursiveAnchor',
        '$anchor',
        'const',
        'contains',
        'propertyNames',
        'minContains',
        'maxContains',
        'contentSchema',
    ];

    public function __construct(
        private readonly SchemaLibraryCheck $libraryCheck,
    ) {
    }

    public function check(Json $schema): SchemaViolations
    {
        $analysis = new SchemaAnalysis($schema);
        $analysis->collectSafetyViolations();
        if (!$analysis->isEmpty()) {
            return $analysis->toViolations();
        }

        $document = $analysis->document;

        if (is_object($document->root) && property_exists($document->root, '$schema')) {
            $declared = $document->root->{'$schema'};
            if (
                !is_string($declared)
                || ($declared !== self::DRAFT_04_SCHEMA_ID
                    && $declared !== self::DRAFT_04_SCHEMA_ID_WITHOUT_HASH)
            ) {
                $analysis->add(
                    new SchemaViolation(
                        SchemaViolationCode::UnsupportedDialect,
                        '/$schema',
                        'Unsupported dialect; only draft-04 schemas may be published.',
                    ),
                );
            }
        }

        foreach ($document->schemaNodes as [$pointer, $node]) {
            foreach (self::LATER_DIALECT_KEYWORDS as $keyword) {
                if (property_exists($node, $keyword)) {
                    $analysis->add(
                        new SchemaViolation(
                            SchemaViolationCode::UnsupportedKeyword,
                            $pointer . '/' . SchemaDocument::escape($keyword),
                            'Keyword "' . $keyword . '" is not supported in draft-04.',
                        ),
                    );
                }
            }
        }

        try {
            $library = $this->libraryCheck->check($schema);
        } catch (Throwable $error) {
            $library = new SchemaViolations([
                new SchemaViolation(
                    SchemaViolationCode::InvalidSchema,
                    '',
                    'Schema library check failed: ' . $error->getMessage(),
                ),
            ]);
        }

        foreach ($library->toArray() as $violation) {
            $analysis->add($violation);
        }

        $analysis->suppressGenericRootInvalidSchema();

        return $analysis->toViolations();
    }
}
