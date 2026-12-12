<?php

declare(strict_types=1);

namespace JsonHub\Core\SchemaPolicy;

use JsonHub\Core\SchemaPolicy\Internal\SchemaAnalysis;
use JsonHub\Core\Types\Json;

/**
 * Decides whether a candidate schema may be handed to the validator library.
 *
 * Pure: no I/O, no library calls. Reports local-only resolvable references,
 * non-consuming reference cycles, base-URI identifiers and the depth limit.
 */
final class SchemaSafetyCheck
{
    public function check(Json $schema): SchemaViolations
    {
        $analysis = new SchemaAnalysis($schema);
        $analysis->collectSafetyViolations();

        return $analysis->toViolations();
    }
}
