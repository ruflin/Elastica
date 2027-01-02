<?php

declare(strict_types=1);

namespace Elastica\Test\Multi;

use Elastica\Multi\ResultSet;
use Elastica\Query;
use Elastica\Response;
use Elastica\ResultSet as BaseResultSet;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('unit')]
class ResultSetTest extends BaseTest
{
    /**
     * @param list<int|string> $keys
     */
    #[DataProvider('provideKeys')]
    public function testIterationFollowsKeys(array $keys): void
    {
        $expected = \array_combine($keys, [$this->createResultSet(), $this->createResultSet()]);
        $multiResultSet = new ResultSet(new Response([]), $expected);

        $this->assertSame($expected, \iterator_to_array($multiResultSet));
        // A second run checks that rewind() starts over
        $this->assertSame($expected, \iterator_to_array($multiResultSet));
    }

    /**
     * @return iterable<string, array{list<int|string>}>
     */
    public static function provideKeys(): iterable
    {
        yield 'list' => [[0, 1]];
        yield 'strings' => [['a', 'b']];
        yield 'integers not starting at 0' => [[1, 2]];
        yield 'integers out of order' => [[5, 0]];
        yield 'empty string and integer' => [['', 0]];
    }

    public function testIterationAfterOffsetUnset(): void
    {
        $first = $this->createResultSet();
        $second = $this->createResultSet();
        $multiResultSet = new ResultSet(new Response([]), [$first, $second]);

        unset($multiResultSet[0]);

        $this->assertSame([1 => $second], \iterator_to_array($multiResultSet));
    }

    public function testExhaustedIterator(): void
    {
        // The '' key must not be returned for the null key of an exhausted iterator
        $multiResultSet = new ResultSet(new Response([]), ['' => $this->createResultSet()]);

        $multiResultSet->next();

        $this->assertFalse($multiResultSet->valid());
        $this->assertNull($multiResultSet->key());
        $this->assertNull($multiResultSet->current());
    }

    private function createResultSet(): BaseResultSet
    {
        return new BaseResultSet(new Response([]), new Query(), []);
    }
}
