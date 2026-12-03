<?php

declare(strict_types=1);

namespace ArchIM\Crm\Infrastructure\Party;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Testing\JsonSchemaContract;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The consumer side of Party's events CRM follows (`CrmParties`): every example of Party's schemas matches them and
 * carries what CRM reads, which the schema requires. Only the JSON files are shared, never Party's classes.
 */
final class PartyEventsContractTest extends TestCase
{
    private const string PARTY_SCHEMAS = PartyContract::PUBLIC_EVENTS;

    /** @return iterable<string, array{string}> */
    public static function followed_provider(): iterable
    {
        yield 'person registered' => [CrmParties::PERSON_REGISTERED];
        yield 'organization registered' => [CrmParties::ORGANIZATION_REGISTERED];
        yield 'personal data erased' => [CrmParties::PERSONAL_DATA_ERASED];
    }

    #[Test]
    #[DataProvider('followed_provider')]
    public function crm_reads_every_example_of_an_event_it_follows(string $publicName): void
    {
        $schemaFile = self::PARTY_SCHEMAS . $publicName . '.json';
        self::assertFileExists($schemaFile, 'CRM subscribes to a name Party publishes');
        $schema = json_decode((string) file_get_contents($schemaFile), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([], array_values(array_diff(['id', 'version'], $schema['required'])), 'Party requires what CRM reads');

        foreach (JsonSchemaContract::examples($schemaFile) as $example) {
            JsonSchemaContract::assertMatches($schemaFile, $example);
            self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $example['id']);
            self::assertIsInt($example['version']);
        }
    }
}
