<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Bulk;
use Elastica\Bulk\Action;
use Elastica\Document;
use Elastica\Script\AbstractScript;
use Elastica\Script\Script;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * PHP turns the field name "0" into an integer key, so such data looks like a list.
 *
 * @internal
 */
class FieldNameZeroDocumentTest extends BaseTest
{
    #[Group('unit')]
    #[DataProvider('bulkProvider')]
    public function testBulkSendsObjects(Document|Script $data, string $opType, string $expectedSource): void
    {
        $bulk = new Bulk($this->_getClient());
        $bulk->addData($data, $opType);

        $this->assertSame($expectedSource, \explode("\n", (string) $bulk)[1]);
    }

    /**
     * @return iterable<string, array{Document|Script, string, string}>
     */
    public static function bulkProvider(): iterable
    {
        yield 'index' => [new Document('1', ['0' => 'x']), Action::OP_TYPE_INDEX, '{"0":"x"}'];
        yield 'create' => [new Document('1', ['0' => 'x']), Action::OP_TYPE_CREATE, '{"0":"x"}'];
        yield 'update' => [new Document('1', ['0' => 'x']), Action::OP_TYPE_UPDATE, '{"doc":{"0":"x"}}'];

        $document = new Document('1', ['0' => 'x']);
        $document->setUpsert(['0' => 'y']);
        yield 'update with upsert' => [$document, Action::OP_TYPE_UPDATE, '{"doc":{"0":"x"},"upsert":{"0":"y"}}'];

        $document = new Document('1', '{"a":1}');
        $document->setUpsert(['0' => 'y']);
        yield 'update with JSON string and upsert' => [$document, Action::OP_TYPE_UPDATE, '{"doc": {"a":1}, "upsert": {"0":"y"}}'];

        $script = new Script('ctx._source.foo = params["0"]', ['0' => 'x']);
        $script->setUpsert(['0' => 'y']);
        yield 'script with upsert' => [
            $script,
            Action::OP_TYPE_UPDATE,
            '{"script":{"source":"ctx._source.foo = params[\"0\"]","params":{"0":"x"}},"upsert":{"0":"y"}}',
        ];
    }

    #[Group('unit')]
    public function testBulkSendsRawDataAsObject(): void
    {
        $bulk = new Bulk($this->_getClient());
        $bulk->addRawData([['index' => ['_id' => '1']], ['x']]);

        $this->assertSame('{"0":"x"}', \explode("\n", (string) $bulk)[1]);
    }

    #[Group('unit')]
    public function testScriptCanBeCreatedFromItsArray(): void
    {
        $script = new Script('return 1', ['0' => 'x']);

        $this->assertEquals($script, AbstractScript::create($script->toArray()));
    }

    #[Group('functional')]
    public function testDocumentWritesAreAccepted(): void
    {
        $index = $this->_createIndex();
        $client = $index->getClient();

        $index->addDocument(new Document('1', ['0' => 'a']));
        $client->updateDocument('1', new Document('1', ['0' => 'b']), $index->getName());
        $this->assertSame(['b'], $index->getDocument('1')->getData());

        $document = new Document('2', ['0' => 'a']);
        $document->setUpsert(['0' => 'c']);
        $client->updateDocument('2', $document, $index->getName());
        $this->assertSame(['c'], $index->getDocument('2')->getData());

        $index->addDocuments([new Document('3', ['0' => 'a'])]);
        $index->updateDocuments([new Document('3', ['0' => 'd'])]);
        $this->assertSame(['d'], $index->getDocument('3')->getData());
    }

    #[Group('functional')]
    public function testScriptWritesAreAccepted(): void
    {
        $index = $this->_createIndex();
        $client = $index->getClient();
        $script = new Script('ctx._source["0"] = params["0"]', ['0' => 'b']);
        $script->setUpsert(['0' => 'a']);

        $client->updateDocument('1', $script, $index->getName());
        $this->assertSame(['a'], $index->getDocument('1')->getData());

        $client->updateDocument('1', $script, $index->getName());
        $this->assertSame(['b'], $index->getDocument('1')->getData());

        $index->refresh();
        $response = $index->updateByQuery('*', new Script('ctx._source["0"] = params["0"]', ['0' => 'c']));
        $this->assertTrue($response->isOk());
        $this->assertSame(['c'], $index->getDocument('1')->getData());
    }
}
