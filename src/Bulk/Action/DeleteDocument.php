<?php

declare(strict_types=1);

namespace Elastica\Bulk\Action;

use Elastica\AbstractUpdateAction;

class DeleteDocument extends AbstractDocument
{
    /**
     * @var string
     */
    protected $_opType = self::OP_TYPE_DELETE;

    protected function _getMetadata(AbstractUpdateAction $action): array
    {
        $metadata = $action->getOptions([
            '_index',
            '_id',
            'version_type',
            'routing',
            'parent',
        ]);

        // Elasticsearch requires a version for external versioning, but rejects it for internal versioning. Documents
        // loaded from Elasticsearch have a version too. 0 is a valid external version, but `getOptions()` filters it out.
        if ($action->hasVersion() && 'internal' !== ($metadata['version_type'] ?? 'internal')) {
            $metadata['version'] = $action->getVersion();
        }

        return $this->_resolveVersionConflicts($action, $this->_addConcurrencyControlMetadata($action, $metadata));
    }
}
