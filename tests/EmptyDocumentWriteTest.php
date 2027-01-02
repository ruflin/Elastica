<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Document;
use Elastica\Script\Script;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\Group;

/**
 * Writes of data without any fields, which have to be sent as `{}`.
 *
 * @internal
 */
class EmptyDocumentWriteTest extends BaseTest
{
    #[Group('functional')]
    public function testAddEmptyDocument(): void
    {
        $index = $this->_createIndex();

        $index->addDocument(new Document('1'));

        $this->assertSame([], $index->getDocument('1')->getData());
    }

    #[Group('functional')]
    public function testUpdateWithEmptyDocument(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['a' => 1]));

        $index->getClient()->updateDocument('1', new Document('1'), $index->getName());

        $this->assertSame(['a' => 1], $index->getDocument('1')->getData());
    }

    #[Group('functional')]
    public function testEmptyDocumentAsUpsert(): void
    {
        $index = $this->_createIndex();
        $document = new Document('1');
        $document->setDocAsUpsert(true);

        $index->getClient()->updateDocument('1', $document, $index->getName());

        $this->assertSame([], $index->getDocument('1')->getData());
    }

    #[Group('functional')]
    public function testDocumentWithEmptyUpsert(): void
    {
        $index = $this->_createIndex();
        $document = new Document('1', ['a' => 1]);
        $document->setUpsert([]);

        $index->getClient()->updateDocument('1', $document, $index->getName());

        $this->assertSame([], $index->getDocument('1')->getData());
    }

    #[Group('functional')]
    public function testScriptWithEmptyUpsert(): void
    {
        $index = $this->_createIndex();
        $script = new Script('ctx._source.a = 1');
        $script->setUpsert([]);

        $index->getClient()->updateDocument('1', $script, $index->getName());

        $this->assertSame([], $index->getDocument('1')->getData());
    }
}
