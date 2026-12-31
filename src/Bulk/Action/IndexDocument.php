<?php

declare(strict_types=1);

namespace Elastica\Bulk\Action;

use Elastica\AbstractUpdateAction;
use Elastica\Document;

class IndexDocument extends AbstractDocument
{
    /**
     * @var string
     */
    protected $_opType = self::OP_TYPE_INDEX;

    public function setDocument(Document $document): AbstractDocument
    {
        parent::setDocument($document);

        $this->setSource($document->getData());

        return $this;
    }

    protected function _getMetadata(AbstractUpdateAction $action): array
    {
        $metadata = $action->getOptions([
            '_index',
            '_id',
            'version',
            'version_type',
            'routing',
            'parent',
            'retry_on_conflict',
        ]);

        // getOptions() filters out zero, which is a valid external version.
        if ('internal' !== ($metadata['version_type'] ?? 'internal') && $action->hasVersion()) {
            $metadata['version'] = $action->getVersion();
        }

        return $this->_resolveVersionConflicts($action, $this->_addConcurrencyControlMetadata($action, $metadata));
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
