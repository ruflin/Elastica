<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Document;
use Elastica\Exception\InvalidException;
use Elastica\Query;
use Elastica\Response;
use Elastica\Result;
use Elastica\ResultSet;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class ResultSetTest extends BaseTest
{
    #[Group('functional')]
    public function testGetters(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['name' => 'elastica search']),
            new Document('2', ['name' => 'elastica library']),
            new Document('3', ['name' => 'elastica test']),
        ]);
        $index->refresh();

        $resultSet = $index->search('elastica search');

        $this->assertEquals(3, $resultSet->getTotalHits());
        $this->assertEquals('eq', $resultSet->getTotalHitsRelation());
        $this->assertGreaterThan(0, $resultSet->getMaxScore());
        $this->assertNotTrue($resultSet->hasTimedOut());
        $this->assertNotTrue($resultSet->hasAggregations());
        $this->assertNotTrue($resultSet->hasSuggests());
        $this->assertIsArray($resultSet->getResults());
        $this->assertNull($resultSet->getPointInTimeId());
        $this->assertCount(3, $resultSet);
    }

    #[Group('functional')]
    public function testArrayAccess(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['name' => 'elastica search']),
            new Document('2', ['name' => 'elastica library']),
            new Document('3', ['name' => 'elastica test']),
        ]);
        $index->refresh();

        $resultSet = $index->search('elastica search');

        $this->assertContainsOnlyInstancesOf(Result::class, $resultSet);
        $this->assertArrayNotHasKey(3, $resultSet);
    }

    #[Group('functional')]
    public function testDocumentsAccess(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['name' => 'elastica search']),
            new Document('2', ['name' => 'elastica library']),
            new Document('3', ['name' => 'elastica test']),
        ]);
        $index->refresh();

        $resultSet = $index->search('elastica search');
        $documents = $resultSet->getDocuments();

        $this->assertIsArray($documents);
        $this->assertCount(3, $documents);
        $this->assertContainsOnlyInstancesOf(Document::class, $documents);
        $this->assertArrayNotHasKey(3, $documents);
        $this->assertEquals('elastica search', $documents[0]->get('name'));
    }

    #[Group('functional')]
    public function testInvalidOffsetCreation(): void
    {
        $this->expectException(InvalidException::class);

        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['name' => 'elastica search']));
        $index->refresh();

        $resultSet = $index->search('elastica search');
        $resultSet[1] = new Result(['_id' => 'fakeresult']);
    }

    #[Group('functional')]
    public function testInvalidOffsetGet(): void
    {
        $this->expectException(InvalidException::class);

        $index = $this->_createIndex();

        $doc = new Document('1', ['name' => 'elastica search']);
        $index->addDocument($doc);
        $index->refresh();

        $index->search('elastica search')[3];
    }

    /**
     * @param int[]    $unset
     * @param string[] $expected
     */
    #[Group('unit')]
    #[DataProvider('unsetOffsetsProvider')]
    public function testIterationSkipsUnsetOffsets(array $unset, array $expected): void
    {
        $resultSet = $this->buildResultSet();

        foreach ($unset as $offset) {
            unset($resultSet[$offset]);
        }

        // Iterate twice to make sure rewind() works as well
        for ($i = 0; $i < 2; ++$i) {
            $ids = [];
            foreach ($resultSet as $offset => $result) {
                $this->assertSame($resultSet[$offset], $result);
                $ids[$offset] = $result->getId();
            }

            $this->assertSame($expected, $ids);
        }
    }

    public static function unsetOffsetsProvider(): iterable
    {
        yield 'first' => [[0], [1 => 'b', 2 => 'c', 3 => 'd']];
        yield 'middle' => [[1], [0 => 'a', 2 => 'c', 3 => 'd']];
        yield 'last' => [[3], [0 => 'a', 1 => 'b', 2 => 'c']];
        yield 'consecutive' => [[1, 2], [0 => 'a', 3 => 'd']];
        yield 'all but last' => [[0, 1, 2], [3 => 'd']];
        yield 'all' => [[0, 1, 2, 3], []];
    }

    #[Group('unit')]
    public function testUnsetDuringIterationVisitsEveryResult(): void
    {
        $resultSet = $this->buildResultSet();
        unset($resultSet[1]);

        $ids = [];
        foreach ($resultSet as $offset => $result) {
            $ids[] = $result->getId();
            unset($resultSet[$offset]);
        }

        $this->assertSame(['a', 'c', 'd'], $ids);
        $this->assertCount(0, $resultSet);
    }

    #[Group('unit')]
    public function testIterationWithOutOfOrderNegativeAndSparseKeys(): void
    {
        $results = [
            2 => new Result(['_id' => 'two']),
            -1 => new Result(['_id' => 'neg']),
            0 => new Result(['_id' => 'zero']),
            1_000_000 => new Result(['_id' => 'million']),
        ];
        $resultSet = new ResultSet(new Response(''), new Query(), $results);

        $ids = [];
        foreach ($resultSet as $offset => $result) {
            $ids[$offset] = $result->getId();
        }

        $this->assertSame([
            2 => 'two',
            -1 => 'neg',
            0 => 'zero',
            1_000_000 => 'million',
        ], $ids);
    }

    private function buildResultSet(): ResultSet
    {
        $results = \array_map(
            static fn (string $id): Result => new Result(['_id' => $id]),
            ['a', 'b', 'c', 'd']
        );

        return new ResultSet(new Response(''), new Query(), $results);
    }
}
