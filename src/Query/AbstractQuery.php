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

        if (isset($data[$name])) {
            $data[$name] = Util::listToObject($data[$name]);
        }

        return $data;
    }

    protected function _getBaseName()
    {
        $shortName = (new \ReflectionClass($this))->getShortName();
        $shortName = \preg_replace('/Query$/', '', $shortName);

        return Util::toSnakeCase($shortName);
    }
}
