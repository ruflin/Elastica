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

    /**
     * A document without any fields is still a document: index and create need a source line for it.
     */
    public function hasSource(): bool
    {
        return [] === $this->_source || parent::hasSource();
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
}
