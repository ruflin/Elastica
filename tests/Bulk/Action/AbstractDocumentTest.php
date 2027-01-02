<?php

declare(strict_types=1);

namespace Elastica\Test\Bulk\Action;

use Elastica\Bulk\Action\AbstractDocument;
use Elastica\Document;
use Elastica\Script\Script;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class AbstractDocumentTest extends BaseTest
{
    #[Group('unit')]
    public function testCreateAbstractDocumentWithInvalidParameter(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The data needs to be a Document or a Script.');

        AbstractDocument::create(new \stdClass());
    }

    #[Group('unit')]
    public function testCreateAbstractDocumentWithScript(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Scripts can only be used with the update operation type.');

        AbstractDocument::create(new Script('foobar'), AbstractDocument::OP_TYPE_CREATE);
    }

    #[Group('unit')]
    #[DataProvider('concurrencyControlProvider')]
    public function testDocumentConcurrencyControlMetadata(string $opType, int $sequenceNumber): void
    {
        $document = new Document('1', ['foo' => 'bar'], 'index');
        $document->setSequenceNumber($sequenceNumber);
        $document->setPrimaryTerm(2);

        $action = AbstractDocument::create($document, $opType);

        $this->assertSame($opType, $action->getOpType());
        $this->assertSame(
            ['_id' => '1', '_index' => 'index', 'if_seq_no' => $sequenceNumber, 'if_primary_term' => 2],
            $action->getMetadata()
        );
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function concurrencyControlProvider(): iterable
    {
        foreach ([AbstractDocument::OP_TYPE_INDEX, AbstractDocument::OP_TYPE_CREATE, AbstractDocument::OP_TYPE_UPDATE, AbstractDocument::OP_TYPE_DELETE] as $opType) {
            yield $opType => [$opType, 5];
            // The first document in a shard has `_seq_no = 0`.
            yield $opType.' with sequence number 0' => [$opType, 0];
        }
    }

    #[Group('unit')]
    public function testScriptConcurrencyControlMetadata(): void
    {
        $script = new Script('ctx._source.foo = params.foo', ['foo' => 'bar'], Script::LANG_PAINLESS, '1');
        $script->setIndex('index');
        $script->setSequenceNumber(0);
        $script->setPrimaryTerm(2);

        $action = AbstractDocument::create($script);

        $this->assertSame(AbstractDocument::OP_TYPE_UPDATE, $action->getOpType());
        $this->assertSame(
            ['_id' => '1', '_index' => 'index', 'if_seq_no' => 0, 'if_primary_term' => 2],
            $action->getMetadata()
        );
    }

    #[Group('unit')]
    public function testDocumentWithoutConcurrencyControlMetadata(): void
    {
        $action = AbstractDocument::create(new Document('1', ['foo' => 'bar'], 'index'));

        $this->assertSame(['_id' => '1', '_index' => 'index'], $action->getMetadata());
    }

    /**
     * @param array<string, int> $expected
     */
    #[Group('unit')]
    #[DataProvider('responseVersionParamsProvider')]
    public function testVersionParamsFromResponseAreNotSentTogether(string $opType, array $expected): void
    {
        $document = $this->createDocumentWithResponseVersionParams();

        $action = AbstractDocument::create($document, $opType);

        $this->assertSame(['_id' => '1', '_index' => 'index'] + $expected, $action->getMetadata());
        $this->assertSame(3, $document->getVersion());
    }

    /**
     * @return iterable<string, array{string, array<string, int>}>
     */
    public static function responseVersionParamsProvider(): iterable
    {
        $concurrencyControl = ['if_seq_no' => 0, 'if_primary_term' => 1];

        yield 'index' => [AbstractDocument::OP_TYPE_INDEX, $concurrencyControl];
        yield 'update' => [AbstractDocument::OP_TYPE_UPDATE, $concurrencyControl];
        yield 'delete' => [AbstractDocument::OP_TYPE_DELETE, $concurrencyControl];
        yield 'create' => [AbstractDocument::OP_TYPE_CREATE, []];
    }

    #[Group('unit')]
    public function testVersionParamsFromResponseSurviveFailedResponse(): void
    {
        $document = $this->createDocumentWithResponseVersionParams();
        // Failed bulk items have no version params.
        $document->setVersionParams(['_id' => '1', 'status' => 409]);

        $this->assertSame(
            ['_id' => '1', '_index' => 'index', 'if_seq_no' => 0, 'if_primary_term' => 1],
            AbstractDocument::create($document)->getMetadata()
        );
    }

    #[Group('unit')]
    #[DataProvider('versionedOpTypeProvider')]
    public function testVersionSetByUserIsSent(string $opType): void
    {
        $document = $this->createDocumentWithResponseVersionParams();
        $document->setVersion(5);

        $this->assertSame(5, AbstractDocument::create($document, $opType)->getMetadata()['version']);

        $document = new Document('1', ['foo' => 'bar'], 'index');
        $document->setVersion(5);
        $document->setSequenceNumber(0);
        $document->setPrimaryTerm(1);

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'version' => 5, 'if_seq_no' => 0, 'if_primary_term' => 1],
            AbstractDocument::create($document, $opType)->getMetadata()
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function versionedOpTypeProvider(): iterable
    {
        yield 'index' => [AbstractDocument::OP_TYPE_INDEX];
        yield 'update' => [AbstractDocument::OP_TYPE_UPDATE];
        yield 'create' => [AbstractDocument::OP_TYPE_CREATE];
    }

    #[Group('unit')]
    public function testBulkIndexPreservesExternalVersionZero(): void
    {
        $document = new Document('1', ['foo' => 'bar'], 'index');
        $document->setVersion(0);
        $document->setParam('version_type', 'external');

        $metadata = AbstractDocument::create($document)->getMetadata();

        $this->assertArrayHasKey('version', $metadata);
        $this->assertSame(0, $metadata['version']);
        $this->assertSame('external', $metadata['version_type']);
    }

    #[Group('unit')]
    public function testExternalVersionReplacesConcurrencyControlFromResponse(): void
    {
        $document = $this->createDocumentWithResponseVersionParams();
        $document->setVersion(5);
        $document->setParam('version_type', 'external');

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'version' => 5, 'version_type' => 'external'],
            AbstractDocument::create($document)->getMetadata()
        );
    }

    #[Group('unit')]
    public function testExternalVersionKeepsConcurrencyControlSetByUser(): void
    {
        $document = new Document('1', ['foo' => 'bar'], 'index');
        $document->setVersion(5);
        $document->setParam('version_type', 'external');
        $document->setSequenceNumber(0);
        $document->setPrimaryTerm(1);

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'version' => 5, 'version_type' => 'external', 'if_seq_no' => 0, 'if_primary_term' => 1],
            AbstractDocument::create($document)->getMetadata()
        );
    }

    #[Group('unit')]
    #[DataProvider('zeroValueProvider')]
    public function testZeroIdAndRoutingAreSent(string $opType, int|string $routing): void
    {
        $document = new Document('0', ['foo' => 'bar'], 'index');
        $document->setRouting($routing);

        $this->assertSame(
            ['_id' => '0', '_index' => 'index', 'routing' => $routing],
            AbstractDocument::create($document, $opType)->getMetadata()
        );
    }

    /**
     * @return iterable<string, array{string, int|string}>
     */
    public static function zeroValueProvider(): iterable
    {
        foreach ([AbstractDocument::OP_TYPE_INDEX, AbstractDocument::OP_TYPE_CREATE, AbstractDocument::OP_TYPE_UPDATE, AbstractDocument::OP_TYPE_DELETE] as $opType) {
            yield $opType.' with string routing' => [$opType, '0'];
            yield $opType.' with integer routing' => [$opType, 0];
        }
    }

    #[Group('unit')]
    #[DataProvider('updateResponseConcurrencyConflictProvider')]
    public function testUpdateDropsResponseConcurrencyControlForUpsertAndRetry(callable $configure, array $expected): void
    {
        $document = $this->createDocumentWithResponseVersionParams();
        $configure($document);

        $this->assertEquals($expected, AbstractDocument::create($document, AbstractDocument::OP_TYPE_UPDATE)->getMetadata());
    }

    /**
     * @return iterable<string, array{callable(Document): mixed, array<string, mixed>}>
     */
    public static function updateResponseConcurrencyConflictProvider(): iterable
    {
        yield 'doc_as_upsert' => [
            static fn (Document $document) => $document->setDocAsUpsert(true),
            ['_id' => '1', '_index' => 'index'],
        ];
        yield 'upsert' => [
            static fn (Document $document) => $document->setUpsert(['foo' => 'upsert']),
            ['_id' => '1', '_index' => 'index'],
        ];
        yield 'retry_on_conflict' => [
            static fn (Document $document) => $document->setRetryOnConflict(3),
            ['_id' => '1', '_index' => 'index', 'retry_on_conflict' => 3],
        ];
    }

    #[Group('unit')]
    public function testUpdateKeepsUserConcurrencyControlWithUpsert(): void
    {
        $document = new Document('1', ['foo' => 'bar'], 'index');
        $document->setSequenceNumber(0);
        $document->setPrimaryTerm(1);
        $document->setDocAsUpsert(true);

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'if_seq_no' => 0, 'if_primary_term' => 1],
            AbstractDocument::create($document, AbstractDocument::OP_TYPE_UPDATE)->getMetadata()
        );
    }

    private function createDocumentWithResponseVersionParams(): Document
    {
        $document = new Document('1', ['foo' => 'bar'], 'index');
        $document->setVersionParams(['_version' => 3, '_seq_no' => 0, '_primary_term' => 1]);

        return $document;
    }
}
