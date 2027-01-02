<?php

declare(strict_types=1);

namespace Elastica\Aggregation;

class Composite extends AbstractAggregation
{
    /**
     * @return $this
     */
    public function setSize(int $size): self
    {
        return $this->setParam('size', $size);
    }

    /**
     * @return $this
     */
    public function addSource(AbstractAggregation $aggregation): self
    {
        return $this->addParam('sources', [$aggregation]);
    }

    /**
     * @return $this
     */
    public function addAfter(?array $checkpoint): self
    {
        if (null === $checkpoint) {
            return $this;
        }

        return $this->setParam('after', $checkpoint);
    }

    public function toArray(): array
    {
        $array = parent::toArray();

        // Sources and the "after" checkpoint are keyed by source name.
        if (isset($array['composite']['sources'])) {
            $array['composite']['sources'] = \array_map($this->_keyedByName(...), $array['composite']['sources']);
        }

        if (isset($array['composite']['after'])) {
            $array['composite']['after'] = $this->_keyedByName($array['composite']['after']);
        }

        return $array;
    }
}
