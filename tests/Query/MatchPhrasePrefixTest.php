<?php

declare(strict_types=1);

namespace Elastica\Test\Query;

use Elastica\Document;
use Elastica\Query\MatchPhrasePrefix;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class MatchPhrasePrefixTest extends BaseTest
{
    #[Group('unit')]
    #[DataProvider('scalarValueProvider')]
    public function testFieldParamsAfterScalarConstructor(bool|int|string $value): void
    {
        $query = new MatchPhrasePrefix('title', $value);
        $this->assertSame($query, $query->setFieldBoost('title', 2.0));
        $query->setFieldAnalyzer('title', 'simple');

        $this->assertSame([
            'match_phrase_prefix' => ['title' => ['query' => $value, 'boost' => 2.0, 'analyzer' => 'simple']],
        ], $query->toArray());
    }

    #[Group('unit')]
    #[DataProvider('scalarValueProvider')]
    public function testFieldParamsAfterSetField(bool|int|string $value): void
    {
        $query = new MatchPhrasePrefix();
        $query->setField('title', $value);
        $query->setFieldBoost('title', 2.0);

        $this->assertSame([
            'match_phrase_prefix' => ['title' => ['query' => $value, 'boost' => 2.0]],
        ], $query->toArray());
    }

    #[Group('unit')]
    #[DataProvider('scalarValueProvider')]
    public function testFieldMaxExpansionsAfterScalarValue(bool|int|string $value): void
    {
        $query = new MatchPhrasePrefix('title', $value);
        $query->setFieldMaxExpansions('title', 10);

        $this->assertSame([
            'match_phrase_prefix' => ['title' => ['query' => $value, 'max_expansions' => 10]],
        ], $query->toArray());
    }

    /**
     * @return iterable<string, array{bool|int|string}>
     */
    public static function scalarValueProvider(): iterable
    {
        yield 'string' => ['text'];
        yield 'empty string' => [''];
        yield 'string zero' => ['0'];
        yield 'integer zero' => [0];
        yield 'false' => [false];
    }

    #[Group('unit')]
    public function testFieldQueryReplacesScalarValue(): void
    {
        $query = new MatchPhrasePrefix('title', 'text');
        $query->setFieldQuery('title', 'replacement');

        $this->assertSame([
            'match_phrase_prefix' => ['title' => ['query' => 'replacement']],
        ], $query->toArray());
    }

    #[Group('unit')]
    public function testFieldParamsAreMergedIntoArrayValue(): void
    {
        $query = new MatchPhrasePrefix('title', ['query' => 'text', 'analyzer' => 'simple']);
        $query->setFieldBoost('title', 2.0);
        $query->setFieldMaxExpansions('title', 10);

        $this->assertSame([
            'match_phrase_prefix' => ['title' => ['query' => 'text', 'analyzer' => 'simple', 'boost' => 2.0, 'max_expansions' => 10]],
        ], $query->toArray());
    }

    #[Group('unit')]
    public function testToArray(): void
    {
        $field = 'test';
        $testQuery = 'Nicolas Ruflin';
        $analyzer = 'myanalyzer';
        $boost = 2.0;
        $maxExpansions = 10;

        $query = new MatchPhrasePrefix();
        $query->setFieldQuery($field, $testQuery);
        $query->setFieldAnalyzer($field, $analyzer);
        $query->setFieldBoost($field, $boost);
        $query->setFieldMaxExpansions($field, $maxExpansions);

        $expectedArray = [
            'match_phrase_prefix' => [
                $field => [
                    'query' => $testQuery,
                    'analyzer' => $analyzer,
                    'boost' => $boost,
                    'max_expansions' => $maxExpansions,
                ],
            ],
        ];

        $this->assertEquals($expectedArray, $query->toArray());
    }

    #[Group('functional')]
    public function testMatchPhrasePrefix(): void
    {
        $client = $this->_getClient();
        $index = $client->getIndex('test');
        $index->create([], [
            'recreate' => true,
        ]);

        $index->addDocuments([
            new Document('1', ['name' => 'Basel-Stadt']),
            new Document('2', ['name' => 'New York']),
            new Document('3', ['name' => 'New Hampshire']),
            new Document('4', ['name' => 'Basel Land']),
        ]);

        $index->refresh();

        $query = new MatchPhrasePrefix();
        $query->setFieldQuery('name', 'New');

        $resultSet = $index->search($query);

        $this->assertEquals(2, $resultSet->count());
    }
}
