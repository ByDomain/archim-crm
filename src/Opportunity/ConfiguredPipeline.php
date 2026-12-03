<?php

declare(strict_types=1);

namespace ArchIM\Crm\Opportunity;

use Assert\Assertion;

/** A pipeline given as a list of stages, for example from the runtime's configuration. */
final readonly class ConfiguredPipeline implements Pipeline
{
    /** @var array<string, PipelineStage> */
    private array $stages;

    /** @param list<PipelineStage> $stages in order, each name once */
    public function __construct(array $stages)
    {
        Assertion::notEmpty($stages, 'A pipeline has at least one stage');
        $byName = [];
        foreach ($stages as $stage) {
            Assertion::keyNotExists($byName, (string) $stage->name, \sprintf('Stage %s is in the pipeline twice', $stage->name));
            $byName[(string) $stage->name] = $stage;
        }
        $this->stages = $byName;
    }

    public function stage(StageName $name): ?PipelineStage
    {
        return $this->stages[(string) $name] ?? null;
    }
}
