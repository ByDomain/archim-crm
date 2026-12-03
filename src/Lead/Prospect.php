<?php

declare(strict_types=1);

namespace ArchIM\Crm\Lead;

use Assert\Assertion;

/**
 * Who a lead is about before it is a party: a person by first and last name or an organization by name. Personal data
 * of the party the lead becomes, sealed with its key (ADR 0011); once that key is forgotten the prospect reads as
 * erased, keeping its kind.
 */
final readonly class Prospect
{
    public const string PERSON = 'person';
    public const string ORGANIZATION = 'organization';
    private const int MAX_LENGTH = 200;

    private function __construct(
        public string $kind,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $name = null,
        public bool $erased = false,
    ) {}

    public static function person(string $firstName, string $lastName): self
    {
        foreach (['first name' => $firstName, 'last name' => $lastName] as $what => $value) {
            Assertion::notBlank(trim($value), \sprintf('A prospect has a %s', $what));
            Assertion::maxLength($value, self::MAX_LENGTH, \sprintf('The %s of a prospect is at most %d characters', $what, self::MAX_LENGTH));
        }

        return new self(self::PERSON, firstName: $firstName, lastName: $lastName);
    }

    public static function organization(string $name): self
    {
        Assertion::notBlank(trim($name), 'A prospect has a name');
        Assertion::maxLength($name, self::MAX_LENGTH, \sprintf('The name of a prospect is at most %d characters', self::MAX_LENGTH));

        return new self(self::ORGANIZATION, name: $name);
    }

    public static function erased(string $kind): self
    {
        Assertion::inArray($kind, [self::PERSON, self::ORGANIZATION], 'A prospect is a person or an organization');

        return new self($kind, erased: true);
    }

    public function isPerson(): bool
    {
        return $this->kind === self::PERSON;
    }
}
