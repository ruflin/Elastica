<?php

declare(strict_types=1);

namespace Elastica\Query;

use Elastica\Util;

/**
 * Geo polygon query.
 *
 * @author Michael Maclean <mgdm@php.net>
 *
 * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-geo-polygon-query.html
 */
class GeoPolygon extends AbstractQuery
{
    /**
     * Key.
     *
     * @var string Key
     */
    protected string $_key;

    /**
     * Points making up polygon.
     *
     * @var array Points making up polygon
     */
    protected array $_points;

    /**
     * Construct polygon query.
     *
     * @param string $key    Key
     * @param array  $points Points making up polygon
     */
    public function __construct(string $key, array $points)
    {
        $this->_key = $key;
        $this->_points = $points;
    }

    public function toArray(): array
    {
        return [
            'geo_polygon' => Util::listToObject([
                $this->_key => [
                    'points' => $this->_points,
                ],
            ]),
        ];
    }

    public function count(): int
    {
        return \count($this->_points);
    }
}
