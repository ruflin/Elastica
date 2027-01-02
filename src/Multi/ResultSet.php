<?php

declare(strict_types=1);

namespace Elastica\Multi;

use Elastica\Response;
use Elastica\ResultSet as BaseResultSet;

/**
 * Elastica multi search result set
 * List of result sets for each search request.
 *
 * @author munkie
 */
class ResultSet implements \Iterator, \ArrayAccess, \Countable
{
    /**
     * Result Sets.
     *
     * @var array|BaseResultSet[] Result Sets
     */
    protected array $_resultSets;

    /**
     * Current position.
     *
     * @var int Current position
     */
    protected $_position = 0;

    protected Response $_response;

    private bool $_currentUnset = false;

    /**
     * @param BaseResultSet[] $resultSets
     */
    public function __construct(Response $response, array $resultSets)
    {
        $this->_response = $response;
        $this->_resultSets = $resultSets;
    }

    /**
     * @return BaseResultSet[]
     */
    public function getResultSets(): array
    {
        return $this->_resultSets;
    }

    /**
     * Returns response object.
     *
     * @return Response Response object
     */
    public function getResponse(): Response
    {
        return $this->_response;
    }

    /**
     * There is at least one result set with error.
     */
    public function hasError(): bool
    {
        foreach ($this->getResultSets() as $resultSet) {
            if ($resultSet->getResponse()->hasError()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return BaseResultSet|null Null if the iterator is not valid
     */
    #[\ReturnTypeWillChange]
    public function current()
    {
        $key = $this->key();

        // A null key must not be used as offset, as PHP reads it as ''
        return null === $key ? null : $this->_resultSets[$key];
    }

    public function next(): void
    {
        if ($this->_currentUnset) {
            $this->_currentUnset = false;

            return;
        }

        \next($this->_resultSets);
        ++$this->_position;
    }

    /**
     * @return int|string|null Key of the result set at the current position, null if the iterator is not valid
     */
    public function key(): int|string|null
    {
        return \key($this->_resultSets);
    }

    public function valid(): bool
    {
        return null !== \key($this->_resultSets);
    }

    public function rewind(): void
    {
        \reset($this->_resultSets);
        $this->_position = 0;
        $this->_currentUnset = false;
    }

    public function count(): int
    {
        return \count($this->_resultSets);
    }

    public function offsetExists($offset): bool
    {
        return isset($this->_resultSets[$offset ?? '']);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->_resultSets[$offset ?? ''] ?? null;
    }

    public function offsetSet($offset, $value): void
    {
        if (null === $offset) {
            $this->_resultSets[] = $value;
        } else {
            $this->_resultSets[$offset] = $value;
        }
    }

    public function offsetUnset($offset): void
    {
        $before = \key($this->_resultSets);
        unset($this->_resultSets[$offset]);

        if (null !== $before && \key($this->_resultSets) !== $before) {
            $this->_currentUnset = true;
        }
    }
}
