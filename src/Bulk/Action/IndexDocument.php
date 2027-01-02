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
            'version_type',
            'routing',
            'parent',
            'retry_on_conflict',
        ]);

        // Elasticsearch requires a version for external versioning, but rejects it for internal versioning. Documents
        // loaded from Elasticsearch have a version too, which is left out. A version set by the user is always sent, so
        // that Elasticsearch reports it instead of indexing the document without the requested check.
        // 0 is a valid external version, but `getOptions()` filters it out.
        $isInternal = 'internal' === ($metadata['version_type'] ?? 'internal');
        if ($action->hasVersion() && !($isInternal && $action->isVersionParamFromResponse('version'))) {
            $metadata['version'] = $action->getVersion();
        }

        return $this->_resolveVersionConflicts($action, $this->_addConcurrencyControlMetadata($action, $metadata));
    }
}
