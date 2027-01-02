<?php

declare(strict_types=1);

namespace Elastica\Bulk\Action;

use Elastica\AbstractUpdateAction;
use Elastica\Document;
use Elastica\Script\AbstractScript;

class UpdateDocument extends IndexDocument
{
    /**
     * @var string
     */
    protected $_opType = self::OP_TYPE_UPDATE;

    public function setDocument(Document $document): AbstractDocument
    {
        parent::setDocument($document);

        $source = ['doc' => self::_toObject($document->getData())];

        if ($document->getDocAsUpsert()) {
            $source['doc_as_upsert'] = true;
        } elseif ($document->hasUpsert()) {
            $source['upsert'] = self::_toObject($document->getUpsert()->getData());
        }

        $this->setSource($source);

        return $this;
    }

    public function setScript(AbstractScript $script): AbstractDocument
    {
        parent::setScript($script);

        // FIXME: can we throw away toArray cast?
        $source = $script->toArray();

        if ($script->getScriptedUpsert()) {
            // Without an upsert Elasticsearch does not run the script on a missing document
            $source['scripted_upsert'] = true;
            $source['upsert'] = new \stdClass();
        }

        if ($script->hasUpsert()) {
            $source['upsert'] = self::_toObject($script->getUpsert()->getData());
        }

        $this->setSource($source);

        return $this;
    }

    /**
     * Elasticsearch rejects `if_seq_no`/`if_primary_term` next to an upsert or `retry_on_conflict`. Values copied from
     * an earlier response are left out in that case, while values set by the user are still sent.
     */
    protected function _resolveVersionConflicts(AbstractUpdateAction $action, array $metadata): array
    {
        $metadata = parent::_resolveVersionConflicts($action, $metadata);

        $isRejected = $action->hasUpsert()
            || ($action instanceof Document && $action->getDocAsUpsert())
            || ($action instanceof AbstractScript && $action->getScriptedUpsert())
            || !empty($metadata['retry_on_conflict']);

        if ($isRejected && $action->isVersionParamFromResponse('if_seq_no') && $action->isVersionParamFromResponse('if_primary_term')) {
            unset($metadata['if_seq_no'], $metadata['if_primary_term']);
        }

        return $metadata;
    }

    /**
     * `doc` and `upsert` have to be JSON objects, but an empty array is encoded as a list.
     *
     * @param array|string $data
     *
     * @return array|\stdClass|string
     */
    private static function _toObject($data)
    {
        return [] === $data ? new \stdClass() : $data;
    }
}
