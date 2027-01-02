<?php

declare(strict_types=1);

namespace Elastica\Query;

use Elastica\Param;
use Elastica\Util;

/**
 * Abstract query object. Should be extended by all query types.
 *
 * @author Nicolas Ruflin <spam@ruflin.com>
 */
abstract class AbstractQuery extends Param
{
    public function toArray()
    {
        $data = parent::toArray();
        $name = $this->_getBaseName();

        if (\is_array($data[$name] ?? null)) {
            $data[$name] = $this->_keyedByField($data[$name]);
        }

        return $data;
    }

    protected function _getBaseName()
    {
        $shortName = (new \ReflectionClass($this))->getShortName();
        $shortName = \preg_replace('/Query$/', '', $shortName);

        return Util::toSnakeCase($shortName);
    }

    /**
     * PHP turns the field name "0" into an integer key, which json_encode() would write as a list.
     *
     * @param array<array-key, mixed> $fields values keyed by field name
     *
     * @return array<array-key, mixed>|\stdClass
     */
    protected function _keyedByField(array $fields)
    {
        return $fields && \array_is_list($fields) ? (object) $fields : $fields;
    }
}
