<?php

declare(strict_types=1);

namespace Elastica\Test\Bulk;

use Elastica\Bulk;
use Elastica\Bulk\Action;
use Elastica\Document;
use Elastica\Index;
use Elastica\Script\Script;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class ActionTest extends BaseTest
{
    #[Group('unit')]
    public function testAction(): void
    {
        $action = new Action();
        $this->assertEquals('index', $action->getOpType());
        $this->assertFalse($action->hasSource());

        $expected = '{"index":{}}'."\n";
        $this->assertEquals($expected, (string) $action);

        $action->setIndex('index');
        $expected = '{"index":{"_index":"index"}}'."\n";
        $this->assertEquals($expected, (string) $action);

        $action->setId('1');
        $expected = '{"index":{"_index":"index","_id":"1"}}'."\n";
        $this->assertEquals($expected, (string) $action);

        $action->setRouting(1);
        $expected = '{"index":{"_index":"index","_id":"1","routing":1}}'."\n";
        $this->assertEquals($expected, (string) $action);

        $client = $this->_getClient();
        $index = new Index($client, 'index2');
        $action->setIndex($index);

        $expected = '{"index":{"_index":"index2","_id":"1","routing":1}}'."\n";
        $this->assertEquals($expected, (string) $action);

        $action->setSource(['user' => 'name']);
        $expected = '{"index":{"_index":"index2","_id":"1","routing":1}}'."\n";
        $expected .= '{"user":"name"}'."\n";
        $this->assertEquals($expected, (string) $action);
        $this->assertTrue($action->hasSource());
        $this->assertFalse(Action::isValidOpType('foo'));
        $this->assertTrue(Action::isValidOpType('delete'));
    }

    #[Group('unit')]
    #[DataProvider('jsonStringUpdateProvider')]
    public function testUpdateWithJsonStringKeepsUpsert(Document|Script $data, string $expectedSource): void
    {
        $bulk = new Bulk($this->_getClient());
        $bulk->addData($data, Action::OP_TYPE_UPDATE);

        $this->assertSame($expectedSource, \explode("\n", (string) $bulk)[1]);
    }

    /**
     * @return iterable<string, array{Document|Script, string}>
     */
    public static function jsonStringUpdateProvider(): iterable
    {
        $document = new Document('1', '{"a":1}');
        $document->setUpsert(['a' => 0]);
        yield 'string doc, array upsert' => [$document, '{"doc": {"a":1}, "upsert": {"a":0}}'];

        $document = new Document('1', '{"a":1}');
        $document->setUpsert(new Document('1', '{"a":0}'));
        yield 'string doc, string upsert' => [$document, '{"doc": {"a":1}, "upsert": {"a":0}}'];

        $document = new Document('1', ['a' => 1]);
        $document->setUpsert(new Document('1', '{"a":0}'));
        yield 'array doc, string upsert' => [$document, '{"doc": {"a":1}, "upsert": {"a":0}}'];

        $script = new Script('return 1');
        $script->setUpsert(new Document('1', '{"a":0}'));
        yield 'script, string upsert' => [$script, '{"script": {"source":"return 1"}, "upsert": {"a":0}}'];
    }

    #[Group('unit')]
    public function testIndexSendsFieldNamedUpsertAsString(): void
    {
        $action = new Action(Action::OP_TYPE_INDEX, [], ['upsert' => 'value']);

        $this->assertSame('{"index":{}}'."\n".'{"upsert":"value"}'."\n", (string) $action);
    }

    #[Group('functional')]
    public function testUpdateWithJsonStringUpserts(): void
    {
        $index = $this->_createIndex();

        $document = new Document('1', '{"a":1}');
        $document->setUpsert(['a' => 0]);
        $index->updateDocuments([$document]);
        $this->assertSame(['a' => 0], $index->getDocument('1')->getData());

        $index->updateDocuments([$document]);
        $this->assertSame(['a' => 1], $index->getDocument('1')->getData());

        $document = new Document('2', ['a' => 1]);
        $document->setUpsert(new Document('2', '{"a":0}'));
        $index->updateDocuments([$document]);
        $this->assertSame(['a' => 0], $index->getDocument('2')->getData());

        $script = new Script('ctx._source.a = 2', null, null, '3');
        $script->setUpsert(new Document('3', '{"a":0}'));
        $bulk = new Bulk($index->getClient());
        $bulk->setIndex($index);
        $bulk->addScript($script);
        $bulk->send();
        $this->assertSame(['a' => 0], $index->getDocument('3')->getData());
    }

    #[Group('unit')]
    #[DataProvider('provideIndexingOpTypes')]
    public function testDocFieldWithStringValueIsNotInsertedAsJson(string $opType): void
    {
        $action = new Action($opType, [], ['doc' => 'hello', 'x' => 1]);

        $this->assertSame('{"'.$opType.'":{}}'."\n".'{"doc":"hello","x":1}'."\n", (string) $action);
    }

    #[Group('functional')]
    #[DataProvider('provideIndexingOpTypes')]
    public function testAddDocumentWithDocFieldWithStringValue(string $opType): void
    {
        $index = $this->_createIndex();

        $bulk = new Bulk($index->getClient());
        $bulk->setIndex($index);
        $bulk->addDocument(new Document('1', ['doc' => 'hello', 'x' => 1]), $opType);
        $bulk->send();

        $this->assertSame(['doc' => 'hello', 'x' => 1], $index->getDocument('1')->getData());
    }

    public static function provideIndexingOpTypes(): iterable
    {
        yield 'index' => [Action::OP_TYPE_INDEX];
        yield 'create' => [Action::OP_TYPE_CREATE];
    }
}
