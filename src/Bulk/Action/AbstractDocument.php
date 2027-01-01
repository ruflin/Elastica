<?php

declare(strict_types=1);

namespace Elastica\Bulk\Action;

use Elastica\AbstractUpdateAction;
use Elastica\Bulk\Action;
use Elastica\Document;
use Elastica\Script\AbstractScript;

abstract class AbstractDocument extends Action
{
    /**
     * @var AbstractScript|Document
     */
    protected $_data;

    /**
     * @param AbstractScript|Document $document
     */
    public function __construct($document)
    {
        $this->setData($document);
    }

    /**
     * @return $this
     */
    public function setDocument(Document $document): self
    {
        $this->_data = $document;

        $metadata = $this->_getMetadata($document);

        $this->setMetadata($metadata);

        return $this;
    }

    /**
     * @return $this
     */
    public function setScript(AbstractScript $script): self
    {
        if (!$this instanceof UpdateDocument) {
            throw new \BadMethodCallException('setScript() can only be used for UpdateDocument');
        }

        $this->_data = $script;

        $metadata = $this->_getMetadata($script);
        $this->setMetadata($metadata);

        return $this;
    }

    /**
     * @param AbstractScript|Document $data
     *
     * @throws \InvalidArgumentException
     *
     * @return $this
     */
    public function setData($data): self
    {
        if ($data instanceof AbstractScript) {
            $this->setScript($data);
        } elseif ($data instanceof Document) {
            $this->setDocument($data);
        } else {
            throw new \InvalidArgumentException('Data should be a Document or a Script.');
        }

        return $this;
    }

    /**
     * Note: This is for backwards compatibility.
     *
     * @return Document|null
     */
    public function getDocument()
    {
        if (!$this->_data instanceof Document) {
            return null;
        }

        return $this->_data;
    }

    /**
     * Note: This is for backwards compatibility.
     *
     * @return AbstractScript|null
     */
    public function getScript()
    {
        if (!$this->_data instanceof AbstractScript) {
            return null;
        }

        return $this->_data;
    }

    /**
     * @return AbstractScript|Document
     */
    public function getData()
    {
        return $this->_data;
    }

    /**
     * Creates a bulk action for a document or a script.
     *
     * The action can be index, update, create or delete based on the $opType param (by default index).
     *
     * @param AbstractScript|Document $data
     */
    public static function create($data, ?string $opType = null): self
    {
        // Check type
        if (!$data instanceof Document && !$data instanceof AbstractScript) {
            throw new \InvalidArgumentException('The data needs to be a Document or a Script.');
        }

        if (null === $opType && $data->hasOpType()) {
            $opType = $data->getOpType();
        }

        // Check that scripts can only be used for updates
        if ($data instanceof AbstractScript) {
            if (null === $opType) {
                $opType = self::OP_TYPE_UPDATE;
            } elseif (self::OP_TYPE_UPDATE !== $opType) {
                throw new \InvalidArgumentException('Scripts can only be used with the update operation type.');
            }
        }

        return match ($opType) {
            self::OP_TYPE_DELETE => new DeleteDocument($data),
            self::OP_TYPE_CREATE => new CreateDocument($data),
            self::OP_TYPE_UPDATE => new UpdateDocument($data),
            self::OP_TYPE_INDEX => new IndexDocument($data),
            default => new IndexDocument($data),
        };
    }

    abstract protected function _getMetadata(AbstractUpdateAction $source): array;

    /**
     * Adds the optimistic concurrency control options (`if_seq_no` and `if_primary_term`) to the metadata.
     *
     * The first document in a shard has `_seq_no = 0`, so these keys cannot be read with `getOptions()`,
     * which filters out falsy values.
     *
     * @param array<string, mixed> $metadata
     *
     * @return array<string, mixed>
     */
    protected function _addConcurrencyControlMetadata(AbstractUpdateAction $action, array $metadata): array
    {
        if ($action->hasSequenceNumber()) {
            $metadata['if_seq_no'] = $action->getSequenceNumber();
        }
        if ($action->hasPrimaryTerm()) {
            $metadata['if_primary_term'] = $action->getPrimaryTerm();
        }

        return $metadata;
    }

    /**
     * Elasticsearch rejects the whole bulk request if an action has both a `version` and `if_seq_no`/`if_primary_term`.
     *
     * Only values copied from an earlier response are removed. Values set by the user are always sent, so that
     * Elasticsearch reports an invalid combination instead of a requested check being skipped silently.
     *
     * @param array<string, mixed> $metadata
     *
     * @return array<string, mixed>
     */
    protected function _resolveVersionConflicts(AbstractUpdateAction $action, array $metadata): array
    {
        if (!isset($metadata['version'], $metadata['if_seq_no'], $metadata['if_primary_term'])) {
            return $metadata;
        }

        // The version type is never copied from a response: the user asked for external versioning.
        if ('internal' !== ($metadata['version_type'] ?? 'internal')) {
            if ($action->isVersionParamFromResponse('if_seq_no') && $action->isVersionParamFromResponse('if_primary_term')) {
                unset($metadata['if_seq_no'], $metadata['if_primary_term']);
            }
        } elseif ($action->isVersionParamFromResponse('version')) {
            unset($metadata['version']);
        }

        return $metadata;
    }
}
