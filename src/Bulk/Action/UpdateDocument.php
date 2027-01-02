<?php

declare(strict_types=1);

namespace Elastica\Bulk\Action;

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

        $source = ['doc' => $document->getData()];

        if ($document->getDocAsUpsert()) {
            $source['doc_as_upsert'] = true;
        } elseif ($document->hasUpsert()) {
            $upsert = $document->getUpsert()->getData();

            if (!empty($upsert)) {
                $source['upsert'] = $upsert;
            }
        }

        $this->setSource($source);

        return $this;
    }

    public function setScript(AbstractScript $script): AbstractDocument
    {
        parent::setScript($script);

        // FIXME: can we throw away toArray cast?
        $source = $script->toArray();

        $upsert = $script->hasUpsert() ? $script->getUpsert()->getData() : [];

        if ($script->getScriptedUpsert()) {
            // Without an upsert Elasticsearch does not run the script on a missing document, and it has to be an object
            $source['scripted_upsert'] = true;
            $source['upsert'] = $upsert ?: new \stdClass();
        } elseif (!empty($upsert)) {
            $source['upsert'] = $upsert;
        }

        $this->setSource($source);

        return $this;
    }
}
