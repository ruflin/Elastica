<?php

declare(strict_types=1);

namespace Elastica\Test\Bulk;

use Elastica\Bulk;
use Elastica\Bulk\Action;
use Elastica\Document;
use Elastica\Script\Script;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class EmptyDocumentTest extends BaseTest
{
    #[Group('unit')]
    #[DataProvider('documentProvider')]
    public function testEmptyDataIsSentAsObject(Document|Script $data, string $opType, string $expected): void
    {
        $bulk = new Bulk($this->_getClient());
        $bulk->addData($data, $opType);

        $this->assertSame($expected, (string) $bulk);
    }

    /**
     * @return iterable<string, array{Document|Script, string, string}>
     */
    public static function documentProvider(): iterable
    {
        yield 'index' => [new Document('1'), Action::OP_TYPE_INDEX, '{"index":{"_id":"1"}}'."\n{}\n"];
        yield 'create' => [new Document('1'), Action::OP_TYPE_CREATE, '{"create":{"_id":"1"}}'."\n{}\n"];
        yield 'delete has no source' => [new Document('1'), Action::OP_TYPE_DELETE, '{"delete":{"_id":"1"}}'."\n"];
        yield 'update' => [new Document('1'), Action::OP_TYPE_UPDATE, '{"update":{"_id":"1"}}'."\n".'{"doc":{}}'."\n"];
        yield 'doc as upsert' => [
            (new Document('1'))->setDocAsUpsert(true),
            Action::OP_TYPE_UPDATE,
            '{"update":{"_id":"1"}}'."\n".'{"doc":{},"doc_as_upsert":true}'."\n",
        ];
        yield 'empty upsert' => [
            (new Document('1', ['a' => 1]))->setUpsert([]),
            Action::OP_TYPE_UPDATE,
            '{"update":{"_id":"1"}}'."\n".'{"doc":{"a":1},"upsert":{}}'."\n",
        ];

        $script = new Script('return 1');
        $script->setUpsert([]);
        $script->setScriptedUpsert(true);
        yield 'scripted upsert' => [
            $script,
            Action::OP_TYPE_UPDATE,
            '{"update":{}}'."\n".'{"script":{"source":"return 1"},"scripted_upsert":true,"upsert":{}}'."\n",
        ];
    }

    #[Group('unit')]
    public function testEmptyRawDataRowIsSentAsObject(): void
    {
        $bulk = new Bulk($this->_getClient());
        $bulk->addRawData([['index' => ['_id' => '1']], [], ['create' => ['_id' => '2']], []]);

        $this->assertSame('{"index":{"_id":"1"}}'."\n{}\n".'{"create":{"_id":"2"}}'."\n{}\n", (string) $bulk);
    }

    #[Group('unit')]
    public function testEmptyRawUpdateDocAndUpsertAreSentAsObjects(): void
    {
        $bulk = new Bulk($this->_getClient());
        $bulk->addRawData([
            ['update' => ['_id' => '1']],
            ['doc' => [], 'doc_as_upsert' => true],
            ['update' => ['_id' => '2']],
            ['doc' => ['a' => 1], 'upsert' => []],
        ]);

        $this->assertSame(
            '{"update":{"_id":"1"}}'."\n".'{"doc":{},"doc_as_upsert":true}'."\n"
            .'{"update":{"_id":"2"}}'."\n".'{"doc":{"a":1},"upsert":{}}'."\n",
            (string) $bulk
        );
    }

    #[Group('functional')]
    public function testEmptyDocumentsAreAccepted(): void
    {
        $index = $this->_createIndex();

        $index->addDocuments([new Document('1'), new Document('2', ['a' => 1])]);
        $bulk = new Bulk($index->getClient());
        $bulk->setIndex($index);
        $bulk->addDocument(new Document('3'), Action::OP_TYPE_CREATE);
        $bulk->send();

        $this->assertSame([], $index->getDocument('1')->getData());
        $this->assertSame(['a' => 1], $index->getDocument('2')->getData());
        $this->assertSame([], $index->getDocument('3')->getData());
    }

    #[Group('functional')]
    public function testEmptyUpdatesAndUpsertsAreAccepted(): void
    {
        $index = $this->_createIndex();

        $index->updateDocuments([
            (new Document('1'))->setDocAsUpsert(true),
            (new Document('2', ['a' => 1]))->setUpsert([]),
        ]);
        $index->updateDocuments([new Document('1')]);

        $script = new Script('ctx._source.b = 2', null, null, '3');
        $script->setUpsert([]);
        $script->setScriptedUpsert(true);

        $bulk = new Bulk($index->getClient());
        $bulk->setIndex($index);
        $bulk->addScript($script);
        $bulk->send();

        $this->assertSame([], $index->getDocument('1')->getData());
        $this->assertSame([], $index->getDocument('2')->getData());
        $this->assertSame(['b' => 2], $index->getDocument('3')->getData());
    }

    #[Group('functional')]
    public function testEmptyRawUpdatesAndUpsertsAreAccepted(): void
    {
        $index = $this->_createIndex();

        $bulk = new Bulk($index->getClient());
        $bulk->setIndex($index);
        $bulk->addRawData([
            ['update' => ['_id' => '1']],
            ['doc' => [], 'doc_as_upsert' => true],
            ['update' => ['_id' => '2']],
            ['doc' => ['a' => 1], 'upsert' => []],
        ]);
        $bulk->send();

        $this->assertSame([], $index->getDocument('1')->getData());
        $this->assertSame([], $index->getDocument('2')->getData());
    }
}
