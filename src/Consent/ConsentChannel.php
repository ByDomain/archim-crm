<?php

declare(strict_types=1);

namespace ArchIM\Crm\Consent;

use ArchIM\Crm\Vocabulary;

/** Through which channel (`email`, `sms`, `phone`, `post`, …): CRM's vocabulary, configured per customer. A channel, not
 * an address: which address of the channel stays in Party. */
final readonly class ConsentChannel implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Vocabulary::assertWord($name, 'channel of consent');

        return new self($name);
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
