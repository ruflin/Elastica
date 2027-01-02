<?php

declare(strict_types=1);

namespace Elastica\Aggregation;

use Elastica\Query\AbstractQuery;

class AdjacencyMatrix extends AbstractAggregation
{
    /**
     * Add a named filter.
     *
     * @return $this
     */
    public function addFilter(AbstractQuery $filter, string $name): self
    {
        return $this->addParam('filters', $filter, $name);
    }

    public function toArray(): array
    {
        $array = parent::toArray();

        if (isset($array['adjacency_matrix']['filters'])) {
            $array['adjacency_matrix']['filters'] = $this->_keyedByName($array['adjacency_matrix']['filters']);
        }

        return $array;
    }

    /**
     * @return $this
     */
    public function setSeparator(string $separator = '&'): self
    {
        return $this->setParam('separator', $separator);
    }
}
