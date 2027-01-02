<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Exception\InvalidException;
use Elastica\Multi\ResultSet as MultiResultSet;
use Elastica\Query;
use Elastica\Response;
use Elastica\Result;
use Elastica\ResultSet;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\Group;

/**
 * A null offset must not be used as an array offset, which PHP 8.5 deprecates.
 *
 * @internal
 */
#[Group('unit')]
class ResultSetNullOffsetTest extends BaseTest
{
    public function testNullOffsetDoesNotExist(): void
    {
        $this->assertFalse(isset($this->createResultSet()[$this->nullOffset()]));
    }

    public function testGetNullOffsetThrows(): void
    {
        $this->expectException(InvalidException::class);
        $this->expectExceptionMessage('Offset does not exist.');

        $this->createResultSet()[$this->nullOffset()];
    }

    public function testAppendThrows(): void
    {
        $resultSet = $this->createResultSet();

        $this->expectException(InvalidException::class);
        $this->expectExceptionMessage('Offset does not exist.');

        $resultSet[$this->nullOffset()] = new Result([]);
    }

    public function testMultiResultSetReadsNullOffsetAsEmptyString(): void
    {
        $resultSet = $this->createResultSet();
        $multiResultSet = new MultiResultSet(new Response([]), ['' => $resultSet]);

        $this->assertTrue(isset($multiResultSet[$this->nullOffset()]));
        $this->assertSame($resultSet, $multiResultSet[$this->nullOffset()]);
    }

    public function testMultiResultSetWithoutEmptyStringKeyHasNoNullOffset(): void
    {
        $multiResultSet = new MultiResultSet(new Response([]), [$this->createResultSet()]);

        $this->assertFalse(isset($multiResultSet[$this->nullOffset()]));
        $this->assertNull($multiResultSet[$this->nullOffset()]);
    }

    public function testUnsetNullOffset(): void
    {
        $resultSet = $this->createResultSet();
        unset($resultSet[$this->nullOffset()]);
        $this->assertCount(1, $resultSet);

        $multiResultSet = new MultiResultSet(new Response([]), ['' => $resultSet, 'a' => $resultSet]);
        unset($multiResultSet[$this->nullOffset()]);
        $this->assertFalse(isset($multiResultSet['']));
        $this->assertCount(1, $multiResultSet);
    }

    public function testResultSetWithEmptyStringKeyHandlesNullOffset(): void
    {
        $first = new Result(['_id' => '1']);
        $replacement = new Result(['_id' => '2']);
        $resultSet = new ResultSet(new Response([]), new Query(), ['' => $first]);

        $this->assertSame($first, $resultSet[$this->nullOffset()]);

        $resultSet[$this->nullOffset()] = $replacement;
        $this->assertSame($replacement, $resultSet->getResults()['']);

        unset($resultSet[$this->nullOffset()]);
        $this->assertCount(0, $resultSet);
    }

    /**
     * Typed as mixed so that static analysis accepts it as an offset.
     */
    private function nullOffset(): mixed
    {
        return null;
    }

    private function createResultSet(): ResultSet
    {
        return new ResultSet(new Response([]), new Query(), [new Result([])]);
    }
}
