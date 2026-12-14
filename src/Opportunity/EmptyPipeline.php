<?php

declare(strict_types=1);

namespace ArchIM\Crm\Opportunity;

/**
 * The pipeline of a customer that has configured none: no stage, so no opportunity is opened and no lead converted
 * until the stages are configured.
 */
final readonly class EmptyPipeline implements Pipeline
{
    public function stage(StageName $name): ?PipelineStage
    {
        return null;
    }
}
