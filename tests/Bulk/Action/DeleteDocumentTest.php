<?php

declare(strict_types=1);

namespace Elastica\Test\Bulk\Action;

use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastica\Bulk;
use Elastica\Bulk\Action\AbstractDocument;
use Elastica\Bulk\Action\DeleteDocument;
use Elastica\Bulk\ResponseSet;
use Elastica\Document;
use Elastica\Exception\Bulk\ResponseException;
use Elastica\Exception\NotFoundException;
use Elastica\Index;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class DeleteDocumentTest extends BaseTest
{
    #[Group('unit')]
    #[DataProvider('externalVersionProvider')]
    public function testExternalVersionIsSent(string $versionType, int $version): void
    {
        $document = $this->createVersionedDocument('1', $version, $versionType);
        $document->setIndex('index');

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'version_type' => $versionType, 'version' => $version],
            (new DeleteDocument($document))->getMetadata()
        );
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function externalVersionProvider(): iterable
    {
        yield 'external' => ['external', 5];
        yield 'external_gte' => ['external_gte', 5];
        yield 'external with version 0' => ['external', 0];
    }

    #[Group('unit')]
    public function testVersionFromResponseIsNotSentWithoutVersionType(): void
    {
        $document = new Document('1', [], 'index');
        $document->setVersionParams(['_version' => 3, '_seq_no' => 0, '_primary_term' => 1]);

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'if_seq_no' => 0, 'if_primary_term' => 1],
            (new DeleteDocument($document))->getMetadata()
        );
    }

    #[Group('unit')]
    public function testVersionFromResponseIsNotSentWithInternalVersionType(): void
    {
        $document = new Document('1', [], 'index');
        $document->setVersionParams(['_version' => 3]);
        $document->setParam('version_type', 'internal');

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'version_type' => 'internal'],
            (new DeleteDocument($document))->getMetadata()
        );
    }

    #[Group('unit')]
    #[DataProvider('internalVersionProvider')]
    public function testVersionSetByUserIsSentForInternalVersioning(?string $versionType, int $version): void
    {
        $document = new Document('1', [], 'index');
        $document->setVersion($version);
        if (null !== $versionType) {
            $document->setParam('version_type', $versionType);
        }

        $this->assertSame($version, (new DeleteDocument($document))->getMetadata()['version'] ?? null);
    }

    /**
     * @return iterable<string, array{string|null, int}>
     */
    public static function internalVersionProvider(): iterable
    {
        yield 'no version type' => [null, 3];
        yield 'no version type with version 0' => [null, 0];
        yield 'internal' => ['internal', 3];
    }

    #[Group('functional')]
    public function testDeleteWithVersionSetByUserWithoutVersionTypeIsRejected(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['name' => 'first']));

        $document = new Document('1');
        $document->setVersion(3);

        try {
            $this->sendInBulk($index, AbstractDocument::OP_TYPE_DELETE, $document);
            $this->fail('Elasticsearch was expected to reject the version.');
        } catch (ClientResponseException $e) {
            $this->assertSame(400, $e->getResponse()->getStatusCode());
            $this->assertStringContainsString('internal versioning can not be used for optimistic concurrency control', $e->getMessage());
        }

        $this->assertSame('first', $index->getDocument('1')->get('name'));
    }

    #[Group('unit')]
    public function testExternalVersionReplacesConcurrencyControlFromResponse(): void
    {
        $document = new Document('1', [], 'index');
        $document->setVersionParams(['_version' => 3, '_seq_no' => 0, '_primary_term' => 1]);
        $document->setVersion(5);
        $document->setParam('version_type', 'external');

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'version_type' => 'external', 'version' => 5],
            (new DeleteDocument($document))->getMetadata()
        );
    }

    #[Group('unit')]
    public function testExternalVersionKeepsConcurrencyControlSetByUser(): void
    {
        $document = $this->createVersionedDocument('1', 5, 'external');
        $document->setIndex('index');
        $document->setSequenceNumber(0);
        $document->setPrimaryTerm(1);

        $this->assertEquals(
            ['_id' => '1', '_index' => 'index', 'version_type' => 'external', 'version' => 5, 'if_seq_no' => 0, 'if_primary_term' => 1],
            (new DeleteDocument($document))->getMetadata()
        );
    }

    #[Group('functional')]
    #[DataProvider('acceptedVersionProvider')]
    public function testDeleteWithExternalVersion(string $versionType, int $version): void
    {
        $index = $this->_createIndex();
        $this->sendInBulk($index, AbstractDocument::OP_TYPE_INDEX, $this->createVersionedDocument('1', 4, 'external'));

        $responses = $this->sendInBulk(
            $index,
            AbstractDocument::OP_TYPE_DELETE,
            $this->createVersionedDocument('1', $version, $versionType)
        );

        $this->assertTrue($responses->isOk());
        $this->assertSame($version, $responses->getBulkResponses()[0]->getData()['_version']);
        $this->assertDocumentIsDeleted($index, '1');
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function acceptedVersionProvider(): iterable
    {
        yield 'external with a newer version' => ['external', 5];
        yield 'external_gte with the same version' => ['external_gte', 4];
    }

    #[Group('functional')]
    #[DataProvider('staleVersionProvider')]
    public function testStaleExternalVersionFailsOnlyForItsDocument(string $versionType, int $version): void
    {
        $index = $this->_createIndex();
        $this->sendInBulk(
            $index,
            AbstractDocument::OP_TYPE_INDEX,
            $this->createVersionedDocument('1', 4, 'external'),
            $this->createVersionedDocument('2', 4, 'external')
        );

        try {
            $this->sendInBulk(
                $index,
                AbstractDocument::OP_TYPE_DELETE,
                $this->createVersionedDocument('1', $version, $versionType),
                $this->createVersionedDocument('2', 5, $versionType)
            );
            $this->fail('A version conflict was expected.');
        } catch (ResponseException $e) {
            $responses = $e->getResponseSet()->getBulkResponses();
            $this->assertCount(2, $responses);
            $this->assertSame(409, $responses[0]->getData()['status']);
            $this->assertSame('version_conflict_engine_exception', $responses[0]->getFullError()['type']);
            $this->assertSame(200, $responses[1]->getData()['status']);
        }

        $this->assertSame(4, $index->getDocument('1')->getVersion());
        $this->assertDocumentIsDeleted($index, '2');
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function staleVersionProvider(): iterable
    {
        yield 'external with the same version' => ['external', 4];
        yield 'external_gte with an older version' => ['external_gte', 3];
        yield 'external with version 0' => ['external', 0];
    }

    #[Group('functional')]
    public function testDeleteDocumentsWithVersionFromElasticsearch(): void
    {
        $index = $this->_createIndex();

        $autoPopulated = (new Document('1', ['name' => 'first']))->setAutoPopulate();
        $index->addDocument($autoPopulated);
        $index->addDocument(new Document('2', ['name' => 'second']));
        $loaded = $index->getDocument('2');

        $this->assertTrue($autoPopulated->hasVersion());
        $this->assertTrue($loaded->hasVersion());

        $this->assertTrue($this->sendInBulk($index, AbstractDocument::OP_TYPE_DELETE, $autoPopulated, $loaded)->isOk());
        $this->assertDocumentIsDeleted($index, '1');
        $this->assertDocumentIsDeleted($index, '2');
    }

    #[Group('functional')]
    public function testDeleteAutoPopulatedDocumentWithExternalVersion(): void
    {
        $index = $this->_createIndex();
        $document = (new Document('1', ['name' => 'first']))->setAutoPopulate();
        $index->addDocument($document);

        $document->setVersion(10);
        $document->setParam('version_type', 'external');

        $this->assertTrue($this->sendInBulk($index, AbstractDocument::OP_TYPE_DELETE, $document)->isOk());
        $this->assertDocumentIsDeleted($index, '1');
    }

    private function createVersionedDocument(string $id, int $version, string $versionType): Document
    {
        $document = new Document($id, ['name' => 'test']);
        $document->setVersion($version);
        $document->setParam('version_type', $versionType);

        return $document;
    }

    private function sendInBulk(Index $index, string $opType, Document ...$documents): ResponseSet
    {
        $bulk = new Bulk($index->getClient());
        $bulk->setIndex($index);
        $bulk->addDocuments($documents, $opType);

        return $bulk->send();
    }

    private function assertDocumentIsDeleted(Index $index, string $id): void
    {
        try {
            $index->getDocument($id);
            $this->fail(\sprintf('Document "%s" was expected to be deleted.', $id));
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }
    }
}
