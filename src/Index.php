<?php

declare(strict_types=1);

namespace Elastica;

use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastic\Elasticsearch\Exception\MissingParameterException;
use Elastic\Elasticsearch\Exception\ServerResponseException;
use Elastic\Transport\Exception\NoNodeAvailableException;
use Elastica\Bulk\ResponseSet;
use Elastica\Exception\Bulk\ResponseException as BulkResponseException;
use Elastica\Exception\ClientException;
use Elastica\Exception\InvalidException;
use Elastica\Exception\NotFoundException;
use Elastica\Index\Recovery as IndexRecovery;
use Elastica\Index\Settings as IndexSettings;
use Elastica\Index\Stats as IndexStats;
use Elastica\Query\AbstractQuery;
use Elastica\ResultSet\BuilderInterface;
use Elastica\Script\AbstractScript;

/**
 * Elastica index object.
 *
 * Handles reads, deletes and configurations of an index
 *
 * @author   Nicolas Ruflin <spam@ruflin.com>
 *
 * @phpstan-import-type TCreateQueryArgsMatching from Query
 */
class Index implements SearchableInterface
{
    /**
     * Index name.
     *
     * @var string Index name
     */
    protected string $_name;

    /**
     * Client object.
     *
     * @var Client Client object
     */
    protected Client $_client;

    /**
     * Creates a new index object.
     *
     * All the communication to and from an index goes of this object
     *
     * @param Client $client Client object
     * @param string $name   Index name
     */
    public function __construct(Client $client, string $name)
    {
        $this->_client = $client;
        $this->_name = $name;
    }

    /**
     * Return Index Stats.
     *
     * @return IndexStats
     */
    public function getStats()
    {
        return new IndexStats($this);
    }

    /**
     * Return Index Recovery.
     *
     * @return IndexRecovery
     */
    public function getRecovery()
    {
        return new IndexRecovery($this);
    }

    /**
     * Sets the mappings for the current index.
     *
     * @param Mapping $mapping MappingType object
     * @param array   $query   querystring when put mapping (for example update_all_types)
     */
    public function setMapping(Mapping $mapping, array $query = []): Response
    {
        return $mapping->send($this, $query);
    }

    /**
     * Gets all mappings for the current index.
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function getMapping(): array
    {
        $response = $this->getClient()->indices()->getMapping(['index' => $this->getName()]);
        $data = $response->asArray();

        // Get first entry as if index is an Alias, the name of the mapping is the real name and not alias name
        $mapping = \array_shift($data);

        return $mapping['mappings'] ?? [];
    }

    /**
     * Returns the index settings object.
     *
     * @return IndexSettings
     */
    public function getSettings()
    {
        return new IndexSettings($this);
    }

    /**
     * @param array|string $data
     *
     * @return Document
     */
    public function createDocument(string $id = '', $data = [])
    {
        return new Document($id, $data, $this);
    }

    /**
     * Uses _bulk to send documents to the server.
     *
     * @param Document[] $docs    Array of Elastica\Document
     * @param array      $options Array of query params to use for query. For possible options check es api
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws BulkResponseException
     * @throws ClientException
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/docs-bulk.html
     */
    public function updateDocuments(array $docs, array $options = []): ResponseSet
    {
        foreach ($docs as $doc) {
            $doc->setIndex($this->getName());
        }

        return $this->getClient()->updateDocuments($docs, $options);
    }

    /**
     * Update entries in the db based on a query.
     *
     * @param AbstractQuery|array|Query|string|null $query   Query object or array
     * @param AbstractScript                        $script  Script
     * @param array                                 $options Optional params
     *
     * @phpstan-param TCreateQueryArgsMatching $query
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/docs-update-by-query.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function updateByQuery($query, AbstractScript $script, array $options = []): Response
    {
        $q = Query::create($query)->getQuery();
        $params = [
            'index' => $this->getName(),
            'body' => [
                'query' => \is_array($q) ? $q : $q->toArray(),
                'script' => $script->toArray()['script'],
            ],
        ];

        return $this->_client->toElasticaResponse(
            $this->_client->updateByQuery(\array_merge($params, $options))
        );
    }

    /**
     * Adds the given document to the search index.
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function addDocument(Document $doc): Response
    {
        $params = ['index' => $this->getName()];

        if (null !== $doc->getId() && '' !== $doc->getId()) {
            $params['id'] = $doc->getId();
        }

        $options = $doc->getOptions(
            [
                'consistency',
                'op_type',
                'parent',
                'percolate',
                'pipeline',
                'refresh',
                'replication',
                'retry_on_conflict',
                'routing',
                'timeout',
            ]
        );

        $options += $this->_getVersionOptions($doc);

        // An empty array is not sent as request body at all
        $params['body'] = [] === $doc->getData() ? new \stdClass() : Util::listToObject($doc->getData());
        $params = \array_merge($params, $options);

        $response = $this->_client->toElasticaResponse($this->_client->index($params));

        $data = $response->getData();
        // set autogenerated id to document
        if ($response->isOk() && (
            $doc->isAutoPopulate() || $this->getClient()->getConfigValue(['document', 'autoPopulate'], false)
        )) {
            if (isset($data['_id']) && !$doc->hasId()) {
                $doc->setId($data['_id']);
            }
            $doc->setVersionParams($data);
        }

        return $response;
    }

    /**
     * Uses _bulk to send documents to the server.
     *
     * @param array|Document[] $docs    Array of Elastica\Document
     * @param array            $options Array of query params to use for query. For possible options check es api
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws BulkResponseException
     * @throws ClientException
     *
     * @return ResponseSet
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/docs-bulk.html
     */
    public function addDocuments(array $docs, array $options = [])
    {
        foreach ($docs as $doc) {
            $doc->setIndex($this->getName());
        }

        return $this->getClient()->addDocuments($docs, $options);
    }

    /**
     * Get the document from search index.
     *
     * @param int|string $id      Document id
     * @param array      $options options for the get request
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     * @throws NotFoundException
     */
    public function getDocument($id, array $options = []): Document
    {
        $params = \array_merge([
            'id' => $id,
            'index' => $this->getName(),
        ], $options);

        try {
            $response = $this->getClient()->get($params);
            $result = $response->asArray();

            if (isset($result['fields'])) {
                $data = $result['fields'];
            } elseif (isset($result['_source'])) {
                $data = $result['_source'];
            } else {
                $data = [];
            }

            $doc = new Document((string) $id, $data, $this->getName());
            $doc->setVersionParams($result);

            return $doc;
        } catch (ClientResponseException $e) {
            // 404 means the index alias doesn't exist which means no indexes have it.
            if (404 === $e->getResponse()->getStatusCode()) {
                throw new NotFoundException('doc id '.$id.' not found');
            }
            // If we don't have a 404 then this is still unexpected so rethrow the exception.
            throw $e;
        }
    }

    /**
     * Deletes a document by its unique identifier.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/docs-delete.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function deleteById(string $id, array $options = []): Response
    {
        if ('' === \trim($id)) {
            throw new NotFoundException('Doc id "'.$id.'" not found and can not be deleted');
        }

        $params = [
            'id' => $id,
            'index' => $this->getName(),
        ];

        return $this->_client->toElasticaResponse(
            $this->_client->delete(\array_merge($params, $options))
        );
    }

    /**
     * Deletes documents matching the given query.
     *
     * @param AbstractQuery|array|Query|string|null $query   Query object or array
     * @param array                                 $options Optional params
     *
     * @phpstan-param TCreateQueryArgsMatching $query
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/docs-delete-by-query.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function deleteByQuery($query, array $options = []): Response
    {
        $query = Query::create($query)->getQuery();

        $params = \array_merge([
            'index' => $this->getName(),
            'body' => ['query' => \is_array($query) ? $query : $query->toArray()],
        ], $options);

        return $this->_client->toElasticaResponse(
            $this->_client->deleteByQuery($params)
        );
    }

    /**
     * Opens a Point-in-Time on the index.
     *
     * @see: https://www.elastic.co/guide/en/elasticsearch/reference/current/point-in-time-api.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function openPointInTime(string $keepAlive): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->openPointInTime(['index' => $this->getName(), 'keep_alive' => $keepAlive])
        );
    }

    /**
     * Deletes the index.
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function delete(): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->delete(['index' => $this->getName()])
        );
    }

    /**
     * Uses the "_bulk" endpoint to delete documents from the server.
     *
     * @param Document[] $docs Array of documents
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws BulkResponseException
     * @throws ClientException
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/docs-bulk.html
     */
    public function deleteDocuments(array $docs): ResponseSet
    {
        foreach ($docs as $doc) {
            $doc->setIndex($this->getName());
        }

        return $this->getClient()->deleteDocuments($docs);
    }

    /**
     * Force merges index.
     *
     * Detailed arguments can be found here in the ES documentation.
     *
     * @param array $args Additional arguments
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-forcemerge.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function forcemerge(array $args = []): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->forcemerge(\array_merge(['index' => $this->getName()], $args))
        );
    }

    /**
     * Refreshes the index.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-refresh.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function refresh(): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->refresh(['index' => $this->getName()])
        );
    }

    /**
     * Creates a new index with the given arguments.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-create-index.html
     *
     * @param array $args    Additional arguments to pass to the Create endpoint
     * @param array $options Associative array of options (option=>value)
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function create(array $args = [], array $options = []): Response
    {
        if ($options['recreate'] ?? false) {
            try {
                $this->delete();
            } catch (ClientResponseException $e) {
                // Index can't be deleted, because it doesn't exist
            }
        }

        unset($options['recreate']);

        $params = \array_merge([
            'index' => $this->getName(),
            'body' => $args,
        ], $options);

        return $this->_client->toElasticaResponse(
            $this->_client->indices()->create($params)
        );
    }

    /**
     * Checks if the given index exists ans is created.
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function exists(): bool
    {
        $response = $this->getClient()->indices()->exists(['index' => $this->getName()]);

        return 200 === $response->getStatusCode();
    }

    public function createSearch($query = '', ?array $options = null, ?BuilderInterface $builder = null): Search
    {
        $search = new Search($this->getClient(), $builder);
        $search->addIndex($this);
        $search->setOptionsAndQuery($options, $query);

        return $search;
    }

    public function search($query = '', ?array $options = null): ResultSet
    {
        $search = $this->createSearch($query, $options);

        return $search->search('', null);
    }

    public function count($query = ''): int
    {
        $search = $this->createSearch($query);

        return $search->count('', false);
    }

    /**
     * Iterates over all documents, matching given query, using "search after" based pagination.
     *
     * @param mixed      $query     search query with sort by unique document field
     * @param int        $batchSize the number of rows to be returned in each batch (e.g. each query size).
     * @param array|null $options   search request options
     *
     * @see \Elastica\Query::setSearchAfter()
     *
     * @return Document[]|\Generator list of all documents matched the given query as iterator
     */
    public function each($query = '', int $batchSize = 100, ?array $options = null): \Generator
    {
        $query = $this->prepareSearchAfterIteratorQuery($query, $batchSize);

        while (true) {
            $documents = $this->search($query, $options)->getDocuments();
            $count = \count($documents);
            if (0 === $count) {
                break;
            }

            foreach ($documents as $document) {
                yield $document;
            }

            if ($count < $batchSize) {
                break;
            }

            $query->setSearchAfter($documents[$count - 1]->getSort());
        }
    }

    /**
     * Iterates over all documents in batches, matching given query, using "search after" based pagination.
     *
     * @param mixed      $query     search query with sort by unique document field
     * @param int        $batchSize the number of rows to be returned in each batch (e.g. each query size).
     * @param array|null $options   search request options
     *
     * @see \Elastica\Query::setSearchAfter()
     *
     * @return Document[][]|\Generator list of document batches matched the given query as iterator
     */
    public function batch($query = '', int $batchSize = 100, ?array $options = null): \Generator
    {
        $query = $this->prepareSearchAfterIteratorQuery($query, $batchSize);

        while (true) {
            $documents = $this->search($query, $options)->getDocuments();
            $count = \count($documents);
            if (0 === $count) {
                break;
            }

            yield $documents;

            if ($count < $batchSize) {
                break;
            }

            $query->setSearchAfter($documents[$count - 1]->getSort());
        }
    }

    private function prepareSearchAfterIteratorQuery(mixed $query, int $batchSize): Query
    {
        if ($batchSize < 1) {
            throw new InvalidException('Batch size must be greater than 0.');
        }

        $query = clone Query::create($query); // if original query is object - keep it intact

        if (!$query->hasParam('sort')) {
            throw new InvalidException('Query must have "sort" parameter in order to use "search after" based iteration.');
        }

        if ($query->hasParam('from') && 0 !== $query->getParam('from')) {
            throw new InvalidException('Query must not specify "from" parameter in order to use "search after" based iteration.');
        }

        $query->setSize($batchSize);

        return $query;
    }

    /**
     * Opens an index.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-open-close.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function open(): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->open(['index' => $this->getName()])
        );
    }

    /**
     * Closes the index.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-open-close.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function close(): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->close(['index' => $this->getName()])
        );
    }

    /**
     * Returns the index name.
     */
    public function getName(): string
    {
        return $this->_name;
    }

    /**
     * Returns index client.
     */
    public function getClient(): Client
    {
        return $this->_client;
    }

    /**
     * Adds an alias to the current index.
     *
     * @param bool $replace If set, an existing alias will be replaced
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-aliases.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function addAlias(string $name, bool $replace = false): Response
    {
        $data = ['actions' => []];

        if ($replace) {
            $status = new Status($this->getClient());
            foreach ($status->getIndicesWithAlias($name) as $index) {
                $data['actions'][] = ['remove' => ['index' => $index->getName(), 'alias' => $name]];
            }
        }

        $data['actions'][] = ['add' => ['index' => $this->getName(), 'alias' => $name]];

        // // TODO: Use only UpdateAliases when dropping support for elasticsearch/elasticsearch 7.x
        // $endpoint = \class_exists(UpdateAliases::class) ? new UpdateAliases() : new Update();
        // $endpoint->setBody($data);

        return $this->_client->toElasticaResponse(
            $this->_client->indices()->updateAliases(['index' => $this->getName(), 'body' => $data])
        );
    }

    /**
     * Removes an alias pointing to the current index.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-aliases.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function removeAlias(string $name): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->deleteAlias(['index' => $this->getName(), 'name' => $name])
        );
    }

    /**
     * Returns all index aliases.
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     *
     * @return string[]
     */
    public function getAliases(): array
    {
        $response = $this->getClient()->indices()->getAlias(['name' => '*']);
        $responseData = $response->asArray();

        if (!isset($responseData[$this->getName()])) {
            return [];
        }

        $data = $responseData[$this->getName()];
        if (!empty($data['aliases'])) {
            return \array_map('strval', \array_keys($data['aliases']));
        }

        return [];
    }

    /**
     * Checks if the index has the given alias.
     */
    public function hasAlias(string $name): bool
    {
        return \in_array($name, $this->getAliases(), true);
    }

    /**
     * Clears the cache of an index.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-clearcache.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function clearCache(): Response
    {
        // TODO: add additional cache clean arguments
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->clearCache(['index' => $this->getName()])
        );
    }

    /**
     * Flushes the index to storage.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-flush.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function flush(array $options = []): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->flush(\array_merge(['index' => $this->getName()], $options))
        );
    }

    /**
     * Can be used to change settings during runtime. One example is to use it for bulk updating.
     *
     * @param array $data Data array
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-update-settings.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function setSettings(array $data): Response
    {
        return $this->_client->toElasticaResponse(
            $this->_client->indices()->putSettings(['index' => $this->getName(), 'body' => $data])
        );
    }

    /**
     * Run the analysis on the index.
     *
     * @param array $body request body for the `_analyze` API, see API documentation for the required properties
     * @param array $args Additional arguments
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/indices-analyze.html
     *
     * @throws MissingParameterException if a required parameter is missing
     * @throws NoNodeAvailableException  if all the hosts are offline
     * @throws ClientResponseException   if the status code of response is 4xx
     * @throws ServerResponseException   if the status code of response is 5xx
     * @throws ClientException
     */
    public function analyze(array $body, array $args = []): array
    {
        $params = \array_merge([
            'index' => $this->getName(),
            'body' => $body,
        ], $args);

        $response = $this->getClient()->indices()->analyze($params);
        $data = $response->asArray();

        // Support for "Explain" parameter, that returns a different response structure from Elastic
        // @see: https://www.elastic.co/guide/en/elasticsearch/reference/current/_explain_analyze.html
        if (isset($body['explain']) && $body['explain']) {
            return $data['detail'];
        }

        return $data['tokens'];
    }

    /**
     * Update document, using update script.
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/docs-update.html
     *
     * @param AbstractScript|Document $data    Document or Script with update data
     * @param array                   $options array of query params to use for query
     */
    public function updateDocument($data, array $options = []): Response
    {
        if (!($data instanceof Document) && !($data instanceof AbstractScript)) {
            throw new \InvalidArgumentException('Data should be a Document or Script');
        }

        if (!$data->hasId()) {
            throw new InvalidException('Document or Script id is not set');
        }

        return $this->_client->updateDocument($data->getId(), $data, $this->getName(), $options);
    }

    /**
     * Returns the versioning and optimistic concurrency control options for an index request.
     *
     * Elasticsearch rejects a version for internal versioning, and `if_seq_no`/`if_primary_term` next to a version.
     * Values copied from an earlier response are left out when they would cause a conflict: an internal version from a
     * response is never sent, and response `if_seq_no`/`if_primary_term` are left out when the user asks for external
     * versioning. Values set by the user are always sent, so that Elasticsearch reports the mistake instead of
     * indexing the document without the requested check.
     *
     * 0 is a valid version and sequence number, so these keys cannot be read with `getOptions()`.
     *
     * @return array<string, int|string>
     */
    private function _getVersionOptions(Document $doc): array
    {
        $options = [];
        $versionType = $doc->hasParam('version_type') ? $doc->getParam('version_type') : null;
        $isInternal = 'internal' === ($versionType ?? 'internal');
        $isCreate = $doc->hasOpType() && Document::OP_TYPE_CREATE === $doc->getOpType();

        if (null !== $versionType) {
            $options['version_type'] = $versionType;
        }

        if ($doc->hasVersion() && !(($isInternal || $isCreate) && $doc->isVersionParamFromResponse('version'))) {
            $options['version'] = $doc->getVersion();
        }

        if (($isCreate || !$isInternal) && $doc->isVersionParamFromResponse('if_seq_no') && $doc->isVersionParamFromResponse('if_primary_term')) {
            return $options;
        }

        if ($doc->hasSequenceNumber() && !($isCreate && $doc->isVersionParamFromResponse('if_seq_no'))) {
            $options['if_seq_no'] = $doc->getSequenceNumber();
        }
        if ($doc->hasPrimaryTerm() && !($isCreate && $doc->isVersionParamFromResponse('if_primary_term'))) {
            $options['if_primary_term'] = $doc->getPrimaryTerm();
        }

        return $options;
    }
}
