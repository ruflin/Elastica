<?php

declare(strict_types=1);

namespace Elastica\Test\Query;

use Elastica\Document;
use Elastica\JSON;
use Elastica\Query\Range;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class RangeTest extends BaseTest
{
    #[Group('functional')]
    public function testQuery(): void
    {
        $client = $this->_getClient();
        $index = $client->getIndex('test');
        $index->create([], [
            'recreate' => true,
        ]);

        $index->addDocuments([
            new Document('1', ['age' => 16, 'height' => 140]),
            new Document('2', ['age' => 21, 'height' => 155]),
            new Document('3', ['age' => 33, 'height' => 160]),
            new Document('4', ['age' => 68, 'height' => 160]),
        ]);

        $index->forcemerge();
        $index->refresh();

        $query = new Range('age', ['gte' => 10, 'lte' => 20]);
        $result = $index->search($query)->count();
        $this->assertEquals(1, $result);

        $query = new Range();
        $query->addField('height', ['gte' => 160]);

        $result = $index->search($query)->count();
        $this->assertEquals(2, $result);
    }

    #[Group('unit')]
    public function testToArray(): void
    {
        $range = new Range();

        $field = ['from' => 20, 'to' => 40];
        $range->addField('age', $field);

        $expectedArray = [
            'range' => [
                'age' => $field,
            ],
        ];

        $this->assertEquals($expectedArray, $range->toArray());
    }

    #[Group('unit')]
    public function testConstruct(): void
    {
        $ranges = ['from' => 20, 'to' => 40];
        $range = new Range(
            'age',
            $ranges
        );

        $expectedArray = [
            'range' => [
                'age' => $ranges,
            ],
        ];

        $this->assertEquals($expectedArray, $range->toArray());
    }

    #[Group('unit')]
    public function testConstructWithFieldNameZero(): void
    {
        $range = new Range('0', ['gte' => 1]);

        $this->assertSame('{"range":{"0":{"gte":1}}}', JSON::stringify($range->toArray()));
    }

    #[Group('unit')]
    public function testConstructWithoutFieldName(): void
    {
        $this->assertSame([], (new Range())->getParams());
        $this->assertSame([], (new Range('', ['gte' => 1]))->getParams());
    }

    #[Group('functional')]
    public function testQueryOnFieldNameZero(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['0' => 1, 'name' => 'first']),
            new Document('2', ['0' => 5, 'name' => 'second']),
        ]);
        $index->refresh();

        $this->assertSame(1, $index->search(new Range('0', ['gte' => 3]))->getTotalHits());
    }
}
