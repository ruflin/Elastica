<?php

declare(strict_types=1);

namespace Elastica\Query;

/**
 * Range query.
 *
 * @author Nicolas Ruflin <spam@ruflin.com>
 *
 * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-range-query.html
 */
class Range extends AbstractQuery
{
    /**
     * Constructor.
     *
     * @param string|null $fieldName Field name
     * @param array       $args      Field arguments
     */
    public function __construct(?string $fieldName = null, array $args = [])
    {
        if (null !== $fieldName && '' !== $fieldName) {
            $this->addField($fieldName, $args);
        }
    }

    /**
     * Adds a range field to the query.
     *
     * @param string $fieldName Field name
     * @param array  $args      Field arguments
     *
     * @return $this
     */
    public function addField(string $fieldName, array $args): self
    {
        return $this->setParam($fieldName, $args);
    }

    /**
     * {@inheritdoc}
     */
    public function toArray()
    {
        $data = parent::toArray();

        // PHP turns the field name "0" into an integer key, which json_encode() would write as a list.
        if (!empty($data['range']) && \array_is_list($data['range'])) {
            $data['range'] = (object) $data['range'];
        }

        return $data;
    }
}
