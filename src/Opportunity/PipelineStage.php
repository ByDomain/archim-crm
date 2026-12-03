<?php

declare(strict_types=1);

namespace ArchIM\Crm\Opportunity;

use Assert\Assertion;

/** An open stage of the pipeline with the probability (percent) that an opportunity in it is won, for the forecast. */
final readonly class PipelineStage
{
    public function __construct(
        public StageName $name,
        public int $probability,
    ) {
        Assertion::range($probability, 0, 100, 'The probability of a stage is 0 to 100 percent');
    }
}
