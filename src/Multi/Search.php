<?php

declare(strict_types=1);

namespace Elastica\Multi;

use Elastica\Client;
use Elastica\JSON;
use Elastica\Search as BaseSearch;

/**
 * Elastica multi search.
 *
 * @author munkie
 *
 * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/search-multi-search.html
 */
class Search
{
    protected Client $_client;

    /**
     * @var array
     */
    protected $_options = [];

    /**
     * @var BaseSearch[]
     */
    protected $_searches = [];
    /**
     * @const string[] valid header options
     */
    private static $HEADER_OPTIONS = [
        'index',
        'types',
        'search_type',
        'routing',
        'preference',
    ];

    private MultiBuilderInterface $_builder;

    public function __construct(Client $client, ?MultiBuilderInterface $builder = null)
    {
        $this->_builder = $builder ?? new MultiBuilder();
        $this->_client = $client;
    }

    public function getClient(): Client
    {
        return $this->_client;
    }

    /**
     * @return $this
     */
    public function clearSearches(): self
    {
        $this->_searches = [];

        return $this;
    }

    /**
     * Adds a search under the given key, replacing the search already using it.
     * Without a key, the search is appended.
     *
     * @return $this
     */
    public function addSearch(BaseSearch $search, int|string|null $key = null): self
    {
        if (null !== $key) {
            $this->_searches[$key] = $search;
        } else {
            $this->_searches[] = $search;
        }

        return $this;
    }

    /**
     * The searches of a list are appended. Any other array keeps its keys.
     *
     * @param BaseSearch[] $searches
     *
     * @return $this
     */
    public function addSearches(array $searches): self
    {
        $isList = \array_is_list($searches);

        foreach ($searches as $key => $search) {
            $this->addSearch($search, $isList ? null : $key);
        }

        return $this;
    }

    /**
     * @param BaseSearch[] $searches
     *
     * @return $this
     */
    public function setSearches(array $searches): self
    {
        $this->clearSearches();
        $this->addSearches($searches);

        return $this;
    }

    /**
     * @return BaseSearch[]
     */
    public function getSearches(): array
    {
        return $this->_searches;
    }

    /**
     * @return $this
     */
    public function setSearchType(string $searchType): self
    {
        return $this->setOption(BaseSearch::OPTION_SEARCH_TYPE, $searchType);
    }

    /**
     * Options for the entire _msearch request, independent of per-search headers.
     *
     * @return $this
     */
    public function setOption(string $key, mixed $value): self
    {
        $this->_options[$key] = $value;

        return $this;
    }

    /**
     * Append a value to a request option, such as a filter_path list.
     *
     * @return $this
     */
    public function addOption(string $key, mixed $value): self
    {
        $this->_options[$key][] = $value;

        return $this;
    }

    public function search(): ResultSet
    {
        $data = $this->_getData();

        $response = $this->getClient()->msearch(\array_merge(['body' => $data], $this->_options));

        return $this->_builder->buildMultiResultSet($this->_client->toElasticaResponse($response), $this->getSearches());
    }

    protected function _getData(): string
    {
        $data = '';
        foreach ($this->getSearches() as $search) {
            $data .= $this->_getSearchData($search);
        }

        return $data;
    }

    protected function _getSearchData(BaseSearch $search): string
    {
        $header = $this->_getSearchDataHeader($search);

        $header = (empty($header)) ? new \stdClass() : $header;
        $query = $search->getQuery();

        // Keep other query options as part of the search body
        $queryOptions = \array_diff_key($search->getOptions(), \array_flip(self::$HEADER_OPTIONS));

        $data = JSON::stringify($header)."\n";
        $data .= JSON::stringify($query->toArray() + $queryOptions)."\n";

        return $data;
    }

    protected function _getSearchDataHeader(BaseSearch $search): array
    {
        $header = $search->getOptions();

        if ($search->hasIndices()) {
            $header['index'] = $search->getIndices();
        }

        // Filter options accepted in the "header"
        return \array_intersect_key($header, \array_flip(self::$HEADER_OPTIONS));
    }
}
