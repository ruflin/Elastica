<?php

declare(strict_types=1);

namespace Elastica\Aggregation;

use Elastica\Exception\InvalidException;
use Elastica\NameableInterface;
use Elastica\Param;
use Elastica\Util;

abstract class AbstractAggregation extends Param implements NameableInterface
{
    protected const METADATA_KEY = 'meta';

    /**
     * @var string The name of this aggregation
     */
    protected $_name;

    /**
     * @var array Subaggregations belonging to this aggregation
     */
    protected $_aggs = [];

    /**
     * @param string $name the name of this aggregation
     */
    public function __construct(string $name)
    {
        $this->setName($name);
    }

    /**
     * Set the name of this aggregation.
     *
     * @return $this
     */
    public function setName(string $name): NameableInterface
    {
        $this->_name = $name;

        return $this;
    }

    /**
     * Retrieve the name of this aggregation.
     */
    public function getName(): string
    {
        return $this->_name;
    }

    /**
     * Retrieve all subaggregations belonging to this aggregation.
     */
    public function getAggs(): array
    {
        return $this->_aggs;
    }

    /**
     * Add a sub-aggregation.
     *
     * @throws InvalidException
     *
     * @return $this
     */
    public function addAggregation(AbstractAggregation $aggregation): self
    {
        if ($aggregation instanceof GlobalAggregation) {
            throw new InvalidException('Global aggregators can only be placed as top level aggregators');
        }

        $this->_aggs[] = $aggregation;

        return $this;
    }

    /**
     * Add metadata to the aggregation.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/agg-metadata.html
     * @see \Elastica\Aggregation\AbstractAggregation::getMeta()
     * @see \Elastica\Aggregation\AbstractAggregation::clearMeta()
     *
     * @param array $meta Metadata to be attached to the aggregation
     *
     * @return $this
     */
    public function setMeta(array $meta): self
    {
        if (!$meta) {
            return $this->clearMeta();
        }

        $this->_setRawParam(self::METADATA_KEY, $meta);

        return $this;
    }

    /**
     * Retrieve the currently configured metadata for the aggregation.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/agg-metadata.html
     * @see \Elastica\Aggregation\AbstractAggregation::setMeta()
     * @see \Elastica\Aggregation\AbstractAggregation::clearMeta()
     */
    public function getMeta(): ?array
    {
        return $this->_rawParams[self::METADATA_KEY] ?? null;
    }

    /**
     * Clears any previously set metadata for this aggregation.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/agg-metadata.html
     * @see \Elastica\Aggregation\AbstractAggregation::setMeta()
     * @see \Elastica\Aggregation\AbstractAggregation::getMeta()
     *
     * @return $this
     */
    public function clearMeta(): self
    {
        unset($this->_rawParams[self::METADATA_KEY]);

        return $this;
    }

    public function toArray(): array
    {
        $array = parent::toArray();

        $baseName = $this->_getBaseName();

        // "order" is keyed by aggregation name: either one map or a list of maps.
        if (isset($array[$baseName]['order']) && \is_array($order = $array[$baseName]['order'])) {
            $firstOrder = $order[0] ?? null;
            $array[$baseName]['order'] = \is_array($firstOrder) || $firstOrder instanceof \stdClass
                ? \array_map(Util::listToObject(...), $order)
                : Util::listToObject($order);
        }

        // "buckets_path" is either one path or a map keyed by script variable name.
        if (isset($array[$baseName]['buckets_path'])) {
            $array[$baseName]['buckets_path'] = Util::listToObject($array[$baseName]['buckets_path']);
        }

        if (\count($this->_aggs)) {
            $array['aggs'] = Util::listToObject($this->_convertArrayable($this->_aggs));
        }

        return $array;
    }

    protected function _getBaseName()
    {
        $shortName = (new \ReflectionClass($this))->getShortName();
        $shortName = \preg_replace('/Aggregation$/', '', $shortName);

        return Util::toSnakeCase($shortName);
    }
}
