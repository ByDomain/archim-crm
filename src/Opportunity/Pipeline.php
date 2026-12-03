<?php

declare(strict_types=1);

namespace ArchIM\Crm\Opportunity;

/**
 * The open stages of opportunities, configured per customer, in their order. Winning and losing are not stages: they
 * close an opportunity for good.
 */
interface Pipeline
{
    /** The stage named so, or null when the pipeline has none. */
    public function stage(StageName $name): ?PipelineStage;
}
