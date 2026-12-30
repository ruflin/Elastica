<?php

declare(strict_types=1);

namespace Elastica\Bulk\Action;

use Elastica\AbstractUpdateAction;

class CreateDocument extends IndexDocument
{
    /**
     * @var string
     */
    protected $_opType = self::OP_TYPE_CREATE;

    /**
     * Elasticsearch accepts neither a version nor `if_seq_no`/`if_primary_term` for create operations, which never
     * overwrite a document anyway. Values set by the user are still sent, so that Elasticsearch reports them.
     */
    protected function _resolveVersionConflicts(AbstractUpdateAction $action, array $metadata): array
    {
        foreach (['version', 'if_seq_no', 'if_primary_term'] as $key) {
            if ($action->isVersionParamFromResponse($key)) {
                unset($metadata[$key]);
            }
        }

        return $metadata;
    }
}
