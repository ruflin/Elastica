<?php

declare(strict_types=1);

namespace Elastica\Test\Script;

use Elastica\Bulk;
use Elastica\Bulk\Action\AbstractDocument;
use Elastica\Document;
use Elastica\Mapping;
use Elastica\Script\Script;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The settings of the update action, like the ID and the routing, and the script params are separate.
 *
 * @internal
 */
class ScriptActionOptionsTest extends BaseTest
{
    #[Group('unit')]
    #[DataProvider('rejectedOptionProvider')]
    public function testParamNamedLikeRejectedOptionIsNotSentAsMetadata(string $name, int|string $value): void
    {
        $script = new Script('return 1', [$name => $value], null, '1');

        $action = AbstractDocument::create($script);

        $this->assertSame(['_id' => '1'], $action->getMetadata());
        $this->assertSame($value, $action->getSource()['script']['params'][$name]);
    }

    /**
     * @return iterable<string, array{string, int|string}>
     */
    public static function rejectedOptionProvider(): iterable
    {
        yield 'version' => ['version', 5];
        yield 'version_type' => ['version_type', 'external'];
        yield 'parent' => ['parent', 'a'];
        yield 'op_type' => ['op_type', 'index'];
    }

    #[Group('unit')]
    public function testSettersDoNotOverwriteScriptParams(): void
    {
        $script = new Script('return 1', ['_id' => 'param id', 'routing' => 'param routing'], null, '1');
        $script->setRouting('r');

        $action = AbstractDocument::create($script);

        $this->assertSame(['_id' => '1', 'routing' => 'r'], $action->getMetadata());
        $this->assertSame(['_id' => 'param id', 'routing' => 'param routing'], $script->toArray()['script']['params']);
    }

    #[Group('unit')]
    public function testSetParamsKeepsActionOptions(): void
    {
        $script = new Script('return 1', null, null, '1');
        $script->setRouting('r');
        $script->setParams(['a' => 1]);

        $this->assertSame(['_id' => '1', 'routing' => 'r'], AbstractDocument::create($script)->getMetadata());
    }

    #[Group('unit')]
    public function testActionOptionsAreStillAvailableAsParams(): void
    {
        $script = new Script('return 1', ['a' => 1], null, '1');
        $script->setRouting('r');

        $expected = ['a' => 1, '_id' => '1', 'routing' => 'r'];
        $this->assertSame($expected, $script->toArray()['script']['params']);
        $this->assertSame($expected, $script->getParams());
        $this->assertSame('r', $script->getParam('routing'));
        $this->assertCount(3, $script);
    }

    #[Group('unit')]
    #[DataProvider('deprecatedOptionProvider')]
    public function testParamIsStillUsedAsOptionWithDeprecation(string $name, int|string $value, string $setter): void
    {
        $script = new Script('return 1');
        $script->setParam($name, $value);

        $deprecations = [];
        \set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $metadata = AbstractDocument::create($script)->getMetadata();
        } finally {
            \restore_error_handler();
        }

        $this->assertSame([$name => $value], $metadata);
        $this->assertCount(1, $deprecations);
        $this->assertStringContainsString('"'.$name.'"', $deprecations[0]);
        $this->assertStringContainsString($setter.'()', $deprecations[0]);
    }

    /**
     * @return iterable<string, array{string, int|string, string}>
     */
    public static function deprecatedOptionProvider(): iterable
    {
        yield '_id' => ['_id', '1', 'setId'];
        yield '_index' => ['_index', 'foo', 'setIndex'];
        yield 'routing' => ['routing', 'r', 'setRouting'];
        yield 'retry_on_conflict' => ['retry_on_conflict', 3, 'setRetryOnConflict'];
        yield 'if_seq_no' => ['if_seq_no', 0, 'setSequenceNumber'];
        yield 'if_primary_term' => ['if_primary_term', 1, 'setPrimaryTerm'];
    }

    #[Group('unit')]
    public function testRoutingNullKeepsParamForTheScriptOnly(): void
    {
        $script = new Script('return 1', ['routing' => 'param'], null, '1');
        $script->setRouting(null);

        $action = AbstractDocument::create($script);

        $this->assertSame(['_id' => '1'], $action->getMetadata());
        $this->assertSame('param', $action->getSource()['script']['params']['routing']);
    }

    #[Group('unit')]
    public function testClearVersionParamsKeepsScriptParam(): void
    {
        $script = new Script('return 1', ['version' => 5]);
        $script->setVersionParams(['_version' => 2, '_seq_no' => 0, '_primary_term' => 1]);
        $script->clearVersionParams();

        $this->assertFalse($script->hasVersion());
        $this->assertFalse($script->hasSequenceNumber());
        $this->assertFalse($script->hasPrimaryTerm());
        $this->assertSame(['version' => 5], $script->getParams());
    }

    #[Group('functional')]
    public function testBulkUpdateWithParamNamedVersion(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['n' => 0]));

        $bulk = new Bulk($index->getClient());
        $bulk->setIndex($index);
        $bulk->addScript(new Script('ctx._source.n = params.version', ['version' => 5], null, '1'));
        $bulk->send();

        $this->assertSame(['n' => 5], $index->getDocument('1')->getData());
    }

    #[Group('functional')]
    public function testUpdateDocumentSendsRoutingOfScript(): void
    {
        $index = $this->_createIndex();
        $index->setMapping(Mapping::create([])->setParam('_routing', ['required' => true]));
        $document = new Document('1', ['n' => 0]);
        $document->setRouting('r');
        $index->addDocument($document);

        $script = new Script('ctx._source.n = params.n', ['n' => 1], null, '1');
        $script->setRouting('r');
        $script->setRefresh(true);
        $script->setTimeout('10s');
        $index->updateDocument($script);

        $this->assertSame(1, $index->count('n:1'));
    }

    #[Group('functional')]
    public function testUpdateDocumentDoesNotUseParamsAsRequestOptions(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['n' => 0]));

        $params = ['routing' => 'other', 'refresh' => 'invalid', 'timeout' => 'invalid', 'n' => 1];
        $index->updateDocument(new Script('ctx._source.n = params.n', $params, null, '1'));

        $this->assertSame(['n' => 1], $index->getDocument('1')->getData());
    }
}
