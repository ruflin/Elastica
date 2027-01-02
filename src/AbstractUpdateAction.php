<?php

declare(strict_types=1);

namespace Elastica;

use Elastica\Exception\InvalidException;

/**
 * Base class for things that can be sent to the update api (Document and
 * Script).
 *
 * @author   Nik Everett <nik9000@gmail.com>
 */
class AbstractUpdateAction extends Param
{
    /**
     * @var Document
     */
    protected $_upsert;

    /**
     * Version params copied from a response by `setVersionParams()`, to tell them apart from values set by the user.
     *
     * @var array<string, int>
     */
    private array $_responseVersionParams = [];

    /**
     * Sets the id of the document.
     *
     * @return $this
     */
    public function setId(?string $id = null): self
    {
        return $this->setParam('_id', $id);
    }

    /**
     * Returns document id.
     *
     * @return string|null Document id
     */
    public function getId(): ?string
    {
        return $this->hasParam('_id') ? $this->getParam('_id') : null;
    }

    public function hasId(): bool
    {
        return null !== $this->getId();
    }

    /**
     * Sets the document index name.
     *
     * @param Index|string $index Index name
     */
    public function setIndex($index): self
    {
        if ($index instanceof Index) {
            $index = $index->getName();
        }

        return $this->setParam('_index', $index);
    }

    /**
     * Get the document index name.
     *
     * @throws InvalidException
     *
     * @return string Index name
     */
    public function getIndex()
    {
        return $this->getParam('_index');
    }

    /**
     * Sets the version parameters of a document for use with optimistic concurrency control.
     *
     * @return $this
     */
    public function setVersionParams(array $responseData): self
    {
        if (isset($responseData['_version'])) {
            $this->setVersion($responseData['_version']);
            $this->_responseVersionParams['version'] = $this->getVersion();
        }

        if (isset($responseData['_seq_no'])) {
            $this->setSequenceNumber($responseData['_seq_no']);
            $this->_responseVersionParams['if_seq_no'] = $this->getSequenceNumber();
        }

        if (isset($responseData['_primary_term'])) {
            $this->setPrimaryTerm($responseData['_primary_term']);
            $this->_responseVersionParams['if_primary_term'] = $this->getPrimaryTerm();
        }

        return $this;
    }

    /**
     * Removes the version parameters (`version`, `if_seq_no` and `if_primary_term`).
     *
     * They are only valid for the index the document was loaded from. Call this before adding a document returned by
     * `Index::getDocument()` to another index, which otherwise fails with a version conflict.
     *
     * @return $this
     */
    public function clearVersionParams(): self
    {
        unset($this->_params['version'], $this->_params['if_seq_no'], $this->_params['if_primary_term']);
        $this->_responseVersionParams = [];

        return $this;
    }

    /**
     * Whether the current value of a version param (`version`, `if_seq_no` or `if_primary_term`) was copied from a
     * response by `setVersionParams()` and not changed since.
     *
     * @internal
     */
    public function isVersionParamFromResponse(string $key): bool
    {
        return isset($this->_responseVersionParams[$key])
            && $this->hasParam($key)
            && $this->getParam($key) === $this->_responseVersionParams[$key];
    }

    /**
     * Sets the sequence number of a document for use with optimistic concurrency control.
     *
     * @param int $number Sequence Number
     *
     * @return $this
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/6.8/optimistic-concurrency-control.html
     */
    public function setSequenceNumber(int $number): self
    {
        return $this->setParam('if_seq_no', $number);
    }

    /**
     * Returns document version.
     *
     * @throws InvalidException
     *
     * @return int Document version
     */
    public function getSequenceNumber(): int
    {
        return $this->getParam('if_seq_no');
    }

    public function hasSequenceNumber(): bool
    {
        return $this->hasParam('if_seq_no');
    }

    /**
     * Sets the primary term of a document for use with optimistic concurrency control.
     *
     * @param int $term Primary Term
     *
     * @return $this
     *
     * @see https://www.elastic.co/guide/en/elasticsearch/reference/6.8/optimistic-concurrency-control.html
     */
    public function setPrimaryTerm(int $term): self
    {
        return $this->setParam('if_primary_term', $term);
    }

    /**
     * Returns document version.
     *
     * @throws InvalidException
     *
     * @return int Document version
     */
    public function getPrimaryTerm(): int
    {
        return $this->getParam('if_primary_term');
    }

    public function hasPrimaryTerm(): bool
    {
        return $this->hasParam('if_primary_term');
    }

    /**
     * Sets the version of a document for use with external versioning.
     *
     * This needs the param `version_type` set to `external` or `external_gte`. Elasticsearch 7.0 and later reject a
     * version without it. Use `setSequenceNumber()` and `setPrimaryTerm()` to only change a document if it was not
     * changed in the meantime.
     *
     * @param int $version Document version
     *
     * @return $this
     *
     * @see https://www.elastic.co/blog/versioning
     */
    public function setVersion($version)
    {
        return $this->setParam('version', (int) $version);
    }

    /**
     * Returns document version.
     *
     * @throws InvalidException
     *
     * @return int|string Document version
     */
    public function getVersion()
    {
        return $this->getParam('version');
    }

    /**
     * @return bool
     */
    public function hasVersion()
    {
        return $this->hasParam('version');
    }

    /**
     * Set operation type.
     *
     * @param string $opType Only accept create
     *
     * @return $this
     */
    public function setOpType($opType)
    {
        return $this->setParam('op_type', $opType);
    }

    /**
     * Get operation type.
     *
     * @throws InvalidException
     *
     * @return string
     */
    public function getOpType()
    {
        return $this->getParam('op_type');
    }

    /**
     * @return bool
     */
    public function hasOpType()
    {
        return $this->hasParam('op_type');
    }

    /**
     * Set routing query param.
     *
     * @param string $value routing
     *
     * @return $this
     */
    public function setRouting($value)
    {
        return $this->setParam('routing', $value);
    }

    /**
     * Get routing parameter.
     *
     * @throws InvalidException
     *
     * @return string
     */
    public function getRouting()
    {
        return $this->getParam('routing');
    }

    /**
     * @return bool
     */
    public function hasRouting()
    {
        return $this->hasParam('routing');
    }

    /**
     * @param array|string $fields
     *
     * @return $this
     */
    public function setFields($fields)
    {
        if (\is_array($fields)) {
            $fields = \implode(',', $fields);
        }

        return $this->setParam('fields', (string) $fields);
    }

    /**
     * @return $this
     */
    public function setFieldsSource()
    {
        return $this->setFields('_source');
    }

    /**
     * @throws InvalidException
     *
     * @return string
     */
    public function getFields()
    {
        return $this->getParam('fields');
    }

    /**
     * @return bool
     */
    public function hasFields()
    {
        return $this->hasParam('fields');
    }

    /**
     * @param int $num
     *
     * @return $this
     */
    public function setRetryOnConflict($num)
    {
        return $this->setParam('retry_on_conflict', (int) $num);
    }

    /**
     * @throws InvalidException
     *
     * @return int
     */
    public function getRetryOnConflict()
    {
        return $this->getParam('retry_on_conflict');
    }

    /**
     * @return bool
     */
    public function hasRetryOnConflict()
    {
        return $this->hasParam('retry_on_conflict');
    }

    /**
     * @param bool|string $refresh
     *
     * @phpstan-param bool|Reindex::REFRESH_* $refresh
     *
     * @return $this
     */
    public function setRefresh($refresh = true)
    {
        if (\is_bool($refresh)) {
            $refresh = $refresh ? Reindex::REFRESH_TRUE : Reindex::REFRESH_FALSE;
        }

        return $this->setParam(Reindex::REFRESH, $refresh);
    }

    /**
     * @throws InvalidException
     *
     * @return bool|string
     */
    public function getRefresh()
    {
        $refresh = $this->getParam('refresh');

        return \in_array($refresh, [Reindex::REFRESH_TRUE, Reindex::REFRESH_FALSE], true)
            ? Reindex::REFRESH_TRUE === $refresh
            : $refresh;
    }

    /**
     * @return bool
     */
    public function hasRefresh()
    {
        return $this->hasParam('refresh');
    }

    /**
     * @param string $timeout
     *
     * @return $this
     */
    public function setTimeout($timeout)
    {
        return $this->setParam('timeout', $timeout);
    }

    /**
     * @throws InvalidException
     *
     * @return bool
     */
    public function getTimeout()
    {
        return $this->getParam('timeout');
    }

    /**
     * @return bool
     */
    public function hasTimeout()
    {
        return $this->hasParam('timeout');
    }

    /**
     * @param string $timeout
     *
     * @return $this
     */
    public function setConsistency($timeout)
    {
        return $this->setParam('consistency', $timeout);
    }

    /**
     * @throws InvalidException
     *
     * @return string
     */
    public function getConsistency()
    {
        return $this->getParam('consistency');
    }

    /**
     * @return bool
     */
    public function hasConsistency()
    {
        return $this->hasParam('consistency');
    }

    /**
     * @param string $timeout
     *
     * @return $this
     */
    public function setReplication($timeout)
    {
        return $this->setParam('replication', $timeout);
    }

    /**
     * @throws InvalidException
     *
     * @return string
     */
    public function getReplication()
    {
        return $this->getParam('replication');
    }

    /**
     * @return bool
     */
    public function hasReplication()
    {
        return $this->hasParam('replication');
    }

    /**
     * @param array|Document $data
     *
     * @return $this
     */
    public function setUpsert($data)
    {
        $document = Document::create($data);
        $this->_upsert = $document;

        return $this;
    }

    /**
     * @return Document
     */
    public function getUpsert()
    {
        return $this->_upsert;
    }

    /**
     * @return bool
     */
    public function hasUpsert()
    {
        return null !== $this->_upsert;
    }

    /**
     * Returns the params with a truthy value. The string "0" and the routing 0 are kept, both are valid values.
     *
     * @param array $fields if empty array all options will be returned
     *
     * @return array
     */
    public function getOptions(array $fields = [])
    {
        $params = $fields ? \array_intersect_key($this->getParams(), \array_flip($fields)) : $this->getParams();

        return \array_filter(
            $params,
            static fn ($value, $key): bool => $value || '0' === $value || ('routing' === $key && 0 === $value),
            \ARRAY_FILTER_USE_BOTH
        );
    }

    public function setParam($key, $value)
    {
        unset($this->_responseVersionParams[$key]);

        return parent::setParam($key, $value);
    }

    public function setParams(array $params)
    {
        $this->_responseVersionParams = [];

        return parent::setParams($params);
    }
}
