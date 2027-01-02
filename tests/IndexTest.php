<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastica\Client;
use Elastica\Document;
use Elastica\Exception\InvalidException;
use Elastica\Exception\NotFoundException;
use Elastica\Index;
use Elastica\Mapping;
use Elastica\Query;
use Elastica\Query\QueryString;
use Elastica\Query\SimpleQueryString;
use Elastica\Query\Term;
use Elastica\Script\Script;
use Elastica\Status;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\RequestInterface;

/**
 * @internal
 */
class IndexTest extends BaseTest
{
    #[Group('functional')]
    public function testMapping(): void
    {
        $index = $this->_createIndex();

        $mappings = new Mapping([
            'id' => ['type' => 'integer', 'store' => true],
            'email' => ['type' => 'text'],
            'username' => ['type' => 'text'],
            'test' => ['type' => 'integer'],
        ]);
        $index->setMapping($mappings);
        $index->addDocument(
            new Document('1', ['id' => 1, 'email' => 'test@test.com', 'username' => 'hanswurst', 'test' => ['2', '3', '5']])
        );
        $index->forcemerge();

        $storedMapping = $index->getMapping();

        $this->assertEquals('integer', $storedMapping['properties']['id']['type']);
        $this->assertEquals(true, $storedMapping['properties']['id']['store']);
        $this->assertEquals('text', $storedMapping['properties']['email']['type']);
        $this->assertEquals('text', $storedMapping['properties']['username']['type']);
        $this->assertEquals('integer', $storedMapping['properties']['test']['type']);
    }

    #[Group('functional')]
    public function testGetMappingAlias(): void
    {
        $index = $this->_createIndex();
        $indexName = $index->getName();

        $aliasName = 'test-mapping-alias';
        $index->addAlias($aliasName);

        $mapping = new Mapping(['id' => ['type' => 'integer', 'store' => 'true']]);
        $index->setMapping($mapping);

        $client = $index->getClient();

        // Index mapping
        $mapping1 = $client->getIndex($indexName)->getMapping();

        // Alias mapping
        $mapping2 = $client->getIndex($aliasName)->getMapping();

        // Make sure, a mapping is set
        $this->assertNotEmpty($mapping1);

        // Alias and index mapping should be identical
        $this->assertEquals($mapping1, $mapping2);
    }

    #[Group('functional')]
    public function testAddRemoveAlias(): void
    {
        $this->expectException(ClientResponseException::class);

        $client = $this->_getClient();

        $indexName1 = 'test1';
        $aliasName = 'test-alias';

        $index = $client->getIndex($indexName1);
        $index->create(
            [
                'settings' => [
                    'index' => [
                        'number_of_shards' => 1,
                        'number_of_replicas' => 0,
                    ],
                ],
            ],
            [
                'recreate' => true,
            ]
        );
        $index->addDocument(new Document('1', ['id' => 1, 'email' => 'test@test.com', 'username' => 'ruflin']));
        $index->refresh();

        $resultSet = $index->search('ruflin');
        $this->assertEquals(1, $resultSet->count());

        $data = $index->addAlias($aliasName, true)->getData();
        $this->assertTrue($data['acknowledged']);

        $response = $index->removeAlias($aliasName)->getData();
        $this->assertTrue($response['acknowledged']);

        $client->getIndex($aliasName)->search('ruflin');
    }

    #[Group('functional')]
    public function testCount(): void
    {
        $index = $this->_createIndex();

        // Add document to normal index
        $doc1 = new Document(null, ['name' => 'ruflin']);
        $doc2 = new Document(null, ['name' => 'nicolas']);

        $index->addDocument($doc1);
        $index->addDocument($doc2);

        $index->refresh();

        $this->assertEquals(2, $index->count());

        $query = new Term();
        $key = 'name';
        $value = 'nicolas';
        $query->setTerm($key, $value);

        $this->assertEquals(1, $index->count($query));
    }

    #[Group('functional')]
    public function testCountGet(): void
    {
        $index = $this->_createIndex();

        // Add document to normal index
        $doc1 = new Document(null, ['name' => 'ruflin']);
        $doc2 = new Document(null, ['name' => 'nicolas']);

        $index->addDocument($doc1);
        $index->addDocument($doc2);

        $index->refresh();

        $this->assertEquals(2, $index->count(''));

        $query = new Term();
        $key = 'name';
        $value = 'nicolas';
        $query->setTerm($key, $value);

        $this->assertEquals(1, $index->count($query));
    }

    #[Group('unit')]
    public function testDeleteDocumentsSetsIndex(): void
    {
        $client = $this->createMock(Client::class);
        $index = new Index($client, 'test');

        $doc1 = new Document('1', ['name' => 'ruflin']);
        $doc2 = new Document('2', ['name' => 'nicolas']);

        $index->deleteDocuments([$doc1, $doc2]);

        $this->assertEquals('test', $doc1->getIndex());
        $this->assertEquals('test', $doc2->getIndex());
    }

    #[Group('functional')]
    public function testDeleteByIdWithIdZero(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('0', ['name' => 'zero']));
        $index->refresh();

        $response = $index->deleteById('0');

        $this->assertSame('deleted', $response->getData()['result']);
        $index->refresh();
        $this->assertSame(0, $index->count());
    }

    #[DataProvider('provideBlankIds')]
    #[Group('unit')]
    public function testDeleteByIdWithBlankId(string $id): void
    {
        $this->expectException(NotFoundException::class);

        $this->_getClient()->getIndex('test')->deleteById($id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBlankIds(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => [" \t\n "];
    }

    #[Group('functional')]
    public function testDeleteByQueryWithQueryString(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['name' => 'ruflin nicolas']),
            new Document('2', ['name' => 'ruflin']),
        ]);
        $index->refresh();

        $response = $index->search('ruflin*');
        $this->assertEquals(2, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(1, $response->count());

        // Delete first document
        $response = $index->deleteByQuery('nicolas');
        $this->assertTrue($response->isOk());

        $index->refresh();

        // Makes sure, document is deleted
        $response = $index->search('ruflin*');
        $this->assertEquals(1, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(0, $response->count());
    }

    #[Group('functional')]
    public function testDeleteByQueryWithQuery(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['name' => 'ruflin nicolas']),
            new Document('2', ['name' => 'ruflin']),
        ]);
        $index->refresh();

        $response = $index->search('ruflin*');
        $this->assertEquals(2, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(1, $response->count());

        // Delete first document
        $response = $index->deleteByQuery(new SimpleQueryString('nicolas'));
        $this->assertTrue($response->isOk());

        $index->refresh();

        // Makes sure, document is deleted
        $response = $index->search('ruflin*');
        $this->assertEquals(1, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(0, $response->count());
    }

    #[Group('functional')]
    public function testDeleteByQueryWithArrayQuery(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['name' => 'ruflin nicolas']),
            new Document('2', ['name' => 'ruflin']),
        ]);
        $index->refresh();

        $response = $index->search('ruflin*');
        $this->assertEquals(2, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(1, $response->count());

        // Delete first document
        $response = $index->deleteByQuery(['query' => ['query_string' => ['query' => 'nicolas']]]);
        $this->assertTrue($response->isOk());

        $index->refresh();

        // Makes sure, document is deleted
        $response = $index->search('ruflin*');
        $this->assertEquals(1, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(0, $response->count());
    }

    #[Group('functional')]
    public function testDeleteByQueryWithQueryAndOptions(): void
    {
        $index = $this->_createIndex(null, true, 2);

        $routing1 = 'first_routing';
        $routing2 = 'second_routing';

        $doc = new Document('1', ['name' => 'ruflin nicolas']);
        $doc->setRouting($routing1);
        $index->addDocument($doc);

        $doc = new Document('2', ['name' => 'ruflin']);
        $doc->setRouting($routing1);
        $index->addDocument($doc);

        $doc = new Document('2', ['name' => 'ruflin']);
        $doc->setRouting($routing1);
        $index->addDocument($doc);

        $index->refresh();

        $response = $index->search('ruflin*');
        $this->assertEquals(2, $response->count());

        $response = $index->search('ruflin*', ['routing' => $routing2]);
        $this->assertEquals(0, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(1, $response->count());

        // Route to the wrong document id; should not delete
        $response = $index->deleteByQuery(new SimpleQueryString('nicolas'), ['routing' => $routing2]);
        $this->assertTrue($response->isOk());

        $index->refresh();

        $response = $index->search('ruflin*');
        $this->assertEquals(2, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(1, $response->count());

        // Delete first document
        $response = $index->deleteByQuery(new SimpleQueryString('nicolas'), ['routing' => $routing1]);
        $this->assertTrue($response->isOk());

        $index->refresh();

        // Makes sure, document is deleted
        $response = $index->search('ruflin*');
        $this->assertEquals(1, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(0, $response->count());
    }

    #[Group('functional')]
    public function testDeleteByIdDoesNotTrimTheId(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('a', ['name' => 'without spaces']),
            new Document(' a ', ['name' => 'with spaces']),
        ]);
        $index->refresh();

        $index->deleteById(' a ');
        $index->refresh();

        $ids = \array_map(static fn (Document $doc) => $doc->getId(), $index->search()->getDocuments());
        $this->assertSame(['a'], $ids);
    }

    #[Group('unit')]
    public function testUpdateDocumentsSetsIndex(): void
    {
        $client = $this->createMock(Client::class);
        $index = new Index($client, 'test');

        $doc1 = new Document('1', ['name' => 'ruflin']);
        $doc2 = new Document('2', ['name' => 'nicolas']);

        $index->updateDocuments([$doc1, $doc2]);

        $this->assertEquals('test', $doc1->getIndex());
        $this->assertEquals('test', $doc2->getIndex());
    }

    #[Group('functional')]
    public function testUpdateByQueryWithQueryString(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['name' => 'ruflin nicolas']),
            new Document('2', ['name' => 'ruflin']),
        ]);
        $index->refresh();

        $response = $index->search('ruflin*');
        $this->assertEquals(2, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(1, $response->count());

        // Update the element, searched by specific word. Should match first one
        $response = $index->updateByQuery('nicolas', new Script('ctx._source.name = "marc"'));
        $this->assertTrue($response->isOk());

        $index->refresh();

        // Makes sure first element is updated and renamed to marc. Should match only second
        $response = $index->search('ruflin*');
        $this->assertEquals(1, $response->count());

        $response = $index->search('marc*');
        $this->assertEquals(1, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(0, $response->count());
    }

    #[Group('functional')]
    public function testUpdateByQueryAll(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['name' => 'ruflin nicolas']),
            new Document('2', ['name' => 'ruflin']),
        ]);
        $index->refresh();

        $response = $index->search('ruflin*');
        $this->assertEquals(2, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(1, $response->count());

        // Update all elements to name "marc"
        $response = $index->updateByQuery('*', new Script('ctx._source.name = "marc"'));
        $this->assertTrue($response->isOk());

        $index->refresh();

        // Because all documents have changed to marc, searching by "ruflin*" should match 0
        $response = $index->search('ruflin*');
        $this->assertEquals(0, $response->count());

        $response = $index->search('marc');
        $this->assertEquals(2, $response->count());

        $response = $index->search('nicolas');
        $this->assertEquals(0, $response->count());
    }

    #[Group('functional')]
    public function testDeleteIndexDeleteAlias(): void
    {
        $indexName = 'test';
        $aliasName = 'test-aliase';

        $client = $this->_getClient();
        $index = $client->getIndex($indexName);

        $index->create([], [
            'recreate' => true,
        ]);
        $index->addAlias($aliasName);

        $status = new Status($client);
        $this->assertTrue($status->indexExists($indexName));
        $this->assertTrue($status->aliasExists($aliasName));

        // Deleting index should also remove alias
        $index->delete();

        $status->refresh();
        $this->assertFalse($status->indexExists($indexName));
        $this->assertFalse($status->aliasExists($aliasName));
    }

    #[Group('functional')]
    public function testOpenPointInTime(): void
    {
        $index = $this->_createIndex();
        $response = $index->openPointInTime('10s');

        $this->assertTrue($response->getStatus() >= 200 && $response->getStatus() < 300);

        $data = $response->getData();
        $this->assertIsArray($data);
        $this->assertArrayHasKey('id', $data);
    }

    #[Group('functional')]
    public function testAddAliasTwoIndices(): void
    {
        $indexName1 = 'test1';
        $aliasName = 'test-alias';

        $client = $this->_getClient();
        $index1 = $client->getIndex($indexName1);

        $index1->create([], [
            'recreate' => true,
        ]);
        $this->_waitForAllocation($index1);
        $index1->addAlias($aliasName);

        $index1->refresh();
        $index1->forcemerge();

        $status = new Status($client);

        $this->assertTrue($status->indexExists($indexName1));

        $this->assertTrue($status->aliasExists($aliasName));
        $this->assertTrue($index1->hasAlias($aliasName));
    }

    #[Group('functional')]
    public function testReplaceAlias(): void
    {
        $indexName1 = 'test1';
        $aliasName = 'test-alias';

        $client = $this->_getClient();
        $index1 = $client->getIndex($indexName1);

        $index1->create([], [
            'recreate' => true,
        ]);
        $index1->addAlias($aliasName);

        $index1->refresh();

        $status = new Status($client);

        $this->assertTrue($status->indexExists($indexName1));
        $this->assertTrue($status->aliasExists($aliasName));
        $this->assertTrue($index1->hasAlias($aliasName));
    }

    #[Group('functional')]
    public function testAddDocumentVersion(): void
    {
        $client = $this->_getClient();
        $index = $client->getIndex('test');
        $index->create([], [
            'recreate' => true,
        ]);

        $doc1 = new Document('1');
        $doc1->set('title', 'Hello world');

        $return = $index->addDocument($doc1);
        $data = $return->getData();
        $this->assertEquals(1, $data['_version']);

        $return = $index->addDocument($doc1);
        $data = $return->getData();
        $this->assertEquals(2, $data['_version']);
    }

    #[Group('functional')]
    public function testAddDocumentAcrossIndices(): void
    {
        $client = $this->_getClient();
        $index1 = $client->getIndex('test');
        $index2 = $client->getIndex('test_2');

        $doc = new Document('1');
        $doc->set('title', 'Hello world');

        $index1->addDocument($doc);

        $index1Doc = $index1->getDocument(1);

        // Sequence number and primary term are bound to the source index/shard;
        // strip them when re-indexing the document into a different index so they
        // are not interpreted as optimistic concurrency control checks on the target.
        $index2Doc = new Document($index1Doc->getId(), $index1Doc->getData());

        $index2->addDocument($index2Doc);
        $reloaded = $index2->getDocument(1);

        $this->assertEquals('Hello world', $reloaded->get('title'));
    }

    #[Group('functional')]
    public function testAddLoadedDocumentToAnotherIndex(): void
    {
        $source = $this->_createIndex();
        $target = $this->_createIndex();
        $source->addDocument(new Document('1', ['title' => 'Hello world']));

        $document = $source->getDocument('1');

        try {
            $target->addDocument($document);
            $this->fail('A version conflict was expected.');
        } catch (ClientResponseException $e) {
            $this->assertSame(409, $e->getResponse()->getStatusCode());
        }

        $target->addDocument($document->clearVersionParams());

        $this->assertSame('Hello world', $target->getDocument('1')->get('title'));
    }

    #[Group('functional')]
    public function testAddLoadedDocumentsToAnotherIndexInBulk(): void
    {
        $source = $this->_createIndex();
        $target = $this->_createIndex();
        $source->addDocument(new Document('1', ['title' => 'Hello world']));

        $document = $source->getDocument('1')->clearVersionParams();

        $this->assertTrue($target->addDocuments([$document])->isOk());
        $this->assertSame('Hello world', $target->getDocument('1')->get('title'));
    }

    #[Group('functional')]
    public function testClearCache(): void
    {
        $index = $this->_createIndex();
        $response = $index->clearCache();
        $this->assertFalse($response->hasError());
    }

    #[Group('functional')]
    public function testFlush(): void
    {
        $index = $this->_createIndex();
        $response = $index->flush();
        $this->assertFalse($response->hasError());
    }

    #[Group('functional')]
    public function testExists(): void
    {
        $index = $this->_createIndex();

        $this->assertTrue($index->exists());

        $index->delete();

        $this->assertFalse($index->exists());
    }

    /**
     * Test $index->delete() return value for unknown index.
     *
     * Tests if deleting an index that does not exist in Elasticsearch,
     * correctly returns a boolean true from the hasError() method of
     * the \Elastica\Response object
     */
    #[Group('functional')]
    public function testDeleteMissingIndexHasError(): void
    {
        $client = $this->_getClient();
        $index = $client->getIndex('index_does_not_exist');

        try {
            $index->delete();
            $this->fail('This should never be reached. Deleting an unknown index will throw an exception');
        } catch (ClientResponseException $error) {
            $this->assertTrue(404 === $error->getCode());
        }
    }

    /**
     * Tests to see if the test type mapping exists when calling $index->getMapping().
     */
    #[Group('functional')]
    public function testIndexGetMapping(): void
    {
        $index = $this->_createIndex();
        $mappings = new Mapping([
            'id' => ['type' => 'integer', 'store' => true],
            'email' => ['type' => 'text'],
            'username' => ['type' => 'text'],
            'test' => ['type' => 'integer'],
        ]);

        $index->setMapping($mappings);
        $index->refresh();
        $indexMappings = $index->getMapping();

        $this->assertEquals('integer', $indexMappings['properties']['id']['type']);
        $this->assertEquals(true, $indexMappings['properties']['id']['store']);
        $this->assertEquals('text', $indexMappings['properties']['email']['type']);
        $this->assertEquals('text', $indexMappings['properties']['username']['type']);
        $this->assertEquals('integer', $indexMappings['properties']['test']['type']);
    }

    #[Group('functional')]
    public function testEmptyIndexGetMapping(): void
    {
        $indexMappings = $this->_createIndex()->getMapping();

        $this->assertEmpty($indexMappings);
    }

    /**
     * Test to see if search Default Limit works.
     */
    #[Group('functional')]
    public function testLimitDefaultIndex(): void
    {
        $client = $this->_getClient();
        $index = $client->getIndex('zero');
        $index->create(['settings' => ['index' => ['number_of_shards' => 1, 'number_of_replicas' => 0]]]);

        $docs = [
            new Document('1', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('2', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('3', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('4', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('5', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('6', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('7', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('8', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('9', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('10', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
            new Document('11', ['id' => 1, 'email' => 'test@test.com', 'username' => 'farrelley']),
        ];
        $index->addDocuments($docs);
        $index->refresh();

        // default limit results  (default limit is 10)
        $resultSet = $index->search('farrelley');
        $this->assertEquals(10, $resultSet->count());

        // limit = 1
        $resultSet = $index->search('farrelley', ['limit' => 1]);
        $this->assertEquals(1, $resultSet->count());
    }

    #[Group('functional')]
    public function testCreate(): void
    {
        $client = $this->_getClient();
        $indexName = 'test';

        $index = $client->getIndex($indexName);
        $index->create([], [
            'wait_for_active_shards' => 'all',
        ]);
        $status = new Status($client);
        $this->assertTrue($status->indexExists($indexName));

        $index = $client->getIndex($indexName);
        $index->create([], [
            'recreate' => true,
            'wait_for_active_shards' => 'all',
        ]);
        $status = new Status($client);
        $this->assertTrue($status->indexExists($indexName));
    }

    #[Group('unit')]
    public function testCreateSearch(): void
    {
        $client = $this->createMock(Client::class);
        $index = new Index($client, 'test');
        $query = new QueryString('test');

        $search = $index->createSearch($query, ['limit' => 5]);

        $expected = [
            'query' => [
                'query_string' => [
                    'query' => 'test',
                ],
            ],
            'size' => 5,
        ];
        $this->assertEquals($expected, $search->getQuery()->toArray());
        $this->assertEquals(['test'], $search->getIndices());
        $this->assertTrue($search->hasIndices());
        $this->assertTrue($search->hasIndexByName('test'));
        $this->assertTrue($search->hasIndex($index));
    }

    #[Group('functional')]
    public function testSearch(): void
    {
        $index = $this->_createIndex();

        $docs = [];
        $docs[] = new Document('1', ['username' => 'hans', 'test' => ['2', '3', '5']]);
        $docs[] = new Document('2', ['username' => 'john', 'test' => ['1', '3', '6']]);
        $docs[] = new Document('3', ['username' => 'rolf', 'test' => ['2', '3', '7']]);
        $index->addDocuments($docs);
        $index->refresh();

        $resultSet = $index->search('rolf');
        $this->assertEquals(1, $resultSet->count());

        $count = $index->count('rolf');
        $this->assertEquals(1, $count);

        // Test if source is returned
        $result = $resultSet->current();
        $this->assertEquals(3, $result->getId());
        $data = $result->getData();
        $this->assertEquals('rolf', $data['username']);

        $count = $index->count();
        $this->assertEquals(3, $count);
    }

    #[Group('functional')]
    public function testSearchGet(): void
    {
        $index = $this->_createIndex();
        $docs = [];
        $docs[] = new Document('1', ['username' => 'hans']);
        $index->addDocuments($docs);
        $index->refresh();

        $resultSet = $index->search('hans', null);
        $this->assertEquals(1, $resultSet->count());

        $count = $index->count('hans');
        $this->assertEquals(1, $count);
    }

    #[Group('functional')]
    public function testForcemerge(): void
    {
        $index = $this->_createIndex();

        // Refreshing after each document writes each one to its own segment.
        foreach (['1', '2', '3'] as $id) {
            $index->addDocuments([new Document($id, ['foo' => 'bar'])], ['refresh' => 'true']);
        }

        $stats = $index->getStats()->getData();
        $this->assertSame(3, $stats['_all']['primaries']['docs']['count']);
        $this->assertGreaterThan(1, $stats['_all']['primaries']['segments']['count']);

        $index->forcemerge(['max_num_segments' => 1]);
        $index->refresh();

        // Deleted documents are not checked: Elasticsearch can retain soft-deleted documents after a merge.
        $stats = $index->getStats()->getData();
        $this->assertSame(3, $stats['_all']['primaries']['docs']['count']);
        $this->assertSame(1, $stats['_all']['primaries']['segments']['count']);
    }

    #[Group('functional')]
    public function testForcemergeForwardsArgsToRequest(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['foo' => 'bar']));
        $index->refresh();

        $index->forcemerge(['max_num_segments' => 1, 'flush' => 'true']);

        $lastRequest = $index->getClient()->getLastRequest();
        $this->assertNotNull($lastRequest);

        \parse_str($lastRequest->getUri()->getQuery(), $query);

        // Without the fix the additional arguments are silently dropped by
        // a malformed array_merge() call in Index::forcemerge().
        $this->assertSame('1', $query['max_num_segments'] ?? null);
        $this->assertSame('true', $query['flush'] ?? null);
    }

    #[Group('functional')]
    public function testAnalyze(): void
    {
        $index = $this->_createIndex();
        $index->refresh();
        $returnedTokens = $index->analyze(['text' => 'foo']);

        $tokens = [
            [
                'token' => 'foo',
                'start_offset' => 0,
                'end_offset' => 3,
                'type' => '<ALPHANUM>',
                'position' => 0,
            ],
        ];

        $this->assertEquals($tokens, $returnedTokens);
    }

    #[Group('functional')]
    public function testRequestEndpoint(): void
    {
        $index = $this->_createIndex();
        $index->refresh();

        $response = $index->getClient()->indices()->analyze(['body' => ['text' => 'foo']]);
        $returnedTokens = $response->asArray()['tokens'];

        $tokens = [
            [
                'token' => 'foo',
                'start_offset' => 0,
                'end_offset' => 3,
                'type' => '<ALPHANUM>',
                'position' => 0,
            ],
        ];

        $this->assertEquals($tokens, $returnedTokens);
    }

    #[Group('functional')]
    public function testAnalyzeExplain(): void
    {
        $index = $this->_createIndex();
        $index->refresh();
        $data = $index->analyze(['text' => 'foo', 'explain' => true], []);

        $this->assertArrayHasKey('custom_analyzer', $data);
    }

    #[Group('functional')]
    public function testGetEmptyAliases(): void
    {
        $indexName = 'test-getaliases';

        $client = $this->_getClient();
        $index = $client->getIndex($indexName);

        $index->create([], [
            'recreate' => true,
        ]);
        $this->_waitForAllocation($index);
        $index->refresh();
        $index->forcemerge();

        $this->assertEquals([], $index->getAliases());
    }

    #[Group('functional')]
    public function testIterateEach(): void
    {
        $index = $this->_createIndex();
        $index->setMapping(new Mapping([
            'country_id' => ['type' => 'integer'],
            'region_id' => ['type' => 'integer'],
        ]));

        $index->addDocuments([
            new Document('1', ['country_id' => 1, 'region_id' => 1]),
            new Document('2', ['country_id' => 1, 'region_id' => 2]),
            new Document('3', ['country_id' => 2, 'region_id' => 3]),
        ]);
        $index->refresh();

        $query = new Query();
        $query->setSize(2);
        $query->setSort([
            'region_id' => 'desc',
        ]);

        $documentIds = [];
        foreach ($index->each($query, 2) as $document) {
            $documentIds[] = $document->getId();
        }

        $this->assertEquals(['3', '2', '1'], $documentIds);
    }

    #[Group('functional')]
    public function testIterateBatch(): void
    {
        $index = $this->_createIndex();
        $index->setMapping(new Mapping([
            'country_id' => ['type' => 'integer'],
            'region_id' => ['type' => 'integer'],
        ]));

        $index->addDocuments([
            new Document('1', ['country_id' => 1, 'region_id' => 1]),
            new Document('2', ['country_id' => 1, 'region_id' => 2]),
            new Document('3', ['country_id' => 2, 'region_id' => 3]),
        ]);
        $index->refresh();

        $query = new Query();
        $query->setSize(2);
        $query->setSort([
            'region_id' => 'desc',
        ]);

        $documentIds = [];
        foreach ($index->batch($query, 2) as $documents) {
            foreach ($documents as $document) {
                $documentIds[] = $document->getId();
            }
        }

        $this->assertEquals(['3', '2', '1'], $documentIds);
    }

    #[Group('functional')]
    public function testIterateThrowsWhenSortIsMissing(): void
    {
        $index = $this->_createIndex();

        $this->expectException(InvalidException::class);
        $this->expectExceptionMessageMatches('/sort/');

        \iterator_to_array($index->each(new Query(), 10));
    }

    #[Group('functional')]
    public function testIterateThrowsWhenFromIsNonZero(): void
    {
        $index = $this->_createIndex();

        $query = new Query();
        $query->setSort(['_id' => 'asc']);
        $query->setFrom(5);

        $this->expectException(InvalidException::class);
        $this->expectExceptionMessageMatches('/from/');

        \iterator_to_array($index->each($query, 10));
    }

    #[Group('functional')]
    public function testIterateThrowsWhenBatchSizeIsZero(): void
    {
        $index = $this->_createIndex();

        $query = new Query();
        $query->setSort(['_id' => 'asc']);

        $this->expectException(InvalidException::class);
        $this->expectExceptionMessageMatches('/[Bb]atch size/');

        \iterator_to_array($index->each($query, 0));
    }

    #[Group('functional')]
    public function testBatchIterateThrowsWhenSortIsMissing(): void
    {
        $index = $this->_createIndex();

        $this->expectException(InvalidException::class);
        $this->expectExceptionMessageMatches('/sort/');

        \iterator_to_array($index->batch(new Query(), 10));
    }

    /**
     * @covers \Elastica\Index::addDocument
     */
    #[Group('functional')]
    public function testAddDocumentWithIfSeqNoAndIfPrimaryTermSucceedsOnMatch(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['title' => 'original']));
        $index->refresh();

        $retrieved = $index->getDocument('1');
        $this->assertTrue($retrieved->hasSequenceNumber());
        $this->assertTrue($retrieved->hasPrimaryTerm());

        $update = new Document('1', ['title' => 'updated']);
        $update->setSequenceNumber($retrieved->getSequenceNumber());
        $update->setPrimaryTerm($retrieved->getPrimaryTerm());

        $response = $index->addDocument($update);
        $this->assertTrue($response->isOk());

        $index->refresh();
        $this->assertSame('updated', $index->getDocument('1')->get('title'));
    }

    /**
     * @covers \Elastica\Index::addDocument
     */
    #[Group('functional')]
    public function testAddDocumentWithStaleIfSeqNoFailsWithVersionConflict(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['title' => 'original']));
        $index->refresh();

        $retrieved = $index->getDocument('1');
        $staleSeqNo = $retrieved->getSequenceNumber();
        $staleTerm = $retrieved->getPrimaryTerm();

        $first = new Document('1', ['title' => 'first update']);
        $first->setSequenceNumber($staleSeqNo);
        $first->setPrimaryTerm($staleTerm);
        $this->assertTrue($index->addDocument($first)->isOk());

        $second = new Document('1', ['title' => 'second update']);
        $second->setSequenceNumber($staleSeqNo);
        $second->setPrimaryTerm($staleTerm);

        $this->expectException(ClientResponseException::class);
        $index->addDocument($second);
    }

    #[Group('functional')]
    #[DataProvider('staleExternalVersionProvider')]
    public function testAddDocumentWithStaleExternalVersionFails(string $versionType, int $version): void
    {
        $index = $this->_createIndex();
        $index->addDocument($this->createVersionedDocument('newer', 5, 'external'));

        try {
            $index->addDocument($this->createVersionedDocument('older', $version, $versionType));
            $this->fail('A version conflict was expected.');
        } catch (ClientResponseException $e) {
            $this->assertSame(409, $e->getResponse()->getStatusCode());
        }

        $this->assertSame('newer', $index->getDocument('1')->get('title'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function staleExternalVersionProvider(): iterable
    {
        yield 'external with an older version' => ['external', 4];
        yield 'external with the same version' => ['external', 5];
        yield 'external with version 0' => ['external', 0];
        yield 'external_gte with an older version' => ['external_gte', 4];
    }

    #[Group('functional')]
    #[DataProvider('acceptedExternalVersionProvider')]
    public function testAddDocumentStoresExternalVersion(string $versionType, int $version): void
    {
        $index = $this->_createIndex();

        $response = $index->addDocument($this->createVersionedDocument('first', $version, $versionType));

        $this->assertSame($version, $response->getData()['_version']);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function acceptedExternalVersionProvider(): iterable
    {
        yield 'external' => ['external', 5];
        yield 'external with version 0' => ['external', 0];
        yield 'external_gte' => ['external_gte', 5];
    }

    #[Group('functional')]
    public function testAddLoadedDocumentWithExternalVersion(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['title' => 'original']));

        $document = $index->getDocument('1');
        $this->assertTrue($document->hasSequenceNumber());
        $document->set('title', 'updated');
        $document->setVersion(10);
        $document->setParam('version_type', 'external');

        $this->assertSame(10, $index->addDocument($document)->getData()['_version']);
        $this->assertSame('updated', $index->getDocument('1')->get('title'));
    }

    #[Group('functional')]
    public function testAddDocumentWithExternalVersionAndConcurrencyControlSetByUserIsRejected(): void
    {
        $index = $this->_createIndex();
        $document = $this->createVersionedDocument('title', 5, 'external');
        $document->setSequenceNumber(0);
        $document->setPrimaryTerm(1);

        $this->expectException(ClientResponseException::class);
        $this->expectExceptionMessage('compare and write operations can not use versioning');

        $index->addDocument($document);
    }

    #[Group('functional')]
    #[DataProvider('explicitInternalVersionProvider')]
    public function testAddDocumentWithExplicitInternalVersionIsRejected(?string $versionType, int $version): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['title' => 'original']));

        $document = new Document('1', ['title' => 'updated']);
        $document->setVersion($version);
        if (null !== $versionType) {
            $document->setParam('version_type', $versionType);
        }

        try {
            $index->addDocument($document);
            $this->fail('Elasticsearch was expected to reject the version.');
        } catch (ClientResponseException $e) {
            $this->assertSame(400, $e->getResponse()->getStatusCode());
            $this->assertStringContainsString('internal versioning can not be used for optimistic concurrency control', $e->getMessage());
        }

        $this->assertSame('original', $index->getDocument('1')->get('title'));
    }

    /**
     * @return iterable<string, array{string|null, int}>
     */
    public static function explicitInternalVersionProvider(): iterable
    {
        yield 'no version type' => [null, 3];
        yield 'no version type with version 0' => [null, 0];
        yield 'internal' => ['internal', 3];
    }

    #[Group('functional')]
    public function testAddLoadedDocumentWithoutExternalVersionTypeSucceeds(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['title' => 'original']));

        $document = $index->getDocument('1');
        $this->assertTrue($document->hasVersion());
        $document->set('title', 'updated');

        $this->assertTrue($index->addDocument($document)->isOk());
        $this->assertSame('updated', $index->getDocument('1')->get('title'));
    }

    #[Group('functional')]
    public function testAddAutoPopulatedDocumentTwiceSucceeds(): void
    {
        $index = $this->_createIndex();
        $document = new Document('1', ['title' => 'first']);
        $document->setAutoPopulate();

        $this->assertTrue($index->addDocument($document)->isOk());
        $this->assertTrue($document->hasVersion());

        $document->set('title', 'second');
        $this->assertTrue($index->addDocument($document)->isOk());
        $this->assertSame('second', $index->getDocument('1')->get('title'));
    }

    #[Group('functional')]
    public function testRefreshTargetsIndexAndNotCluster(): void
    {
        $index = $this->_createIndex();
        $client = $index->getClient();

        $response = $index->refresh();

        $this->assertTrue($response->isOk());

        $lastRequest = $client->getLastRequest();
        $this->assertInstanceOf(RequestInterface::class, $lastRequest);
        $this->assertSame(
            \sprintf('/%s/_refresh', $index->getName()),
            $lastRequest->getUri()->getPath(),
            'Index::refresh() must target the specific index, not the whole cluster'
        );
    }

    #[Group('functional')]
    public function testClearCacheTargetsIndexAndNotCluster(): void
    {
        $index = $this->_createIndex();

        $response = $index->clearCache();

        $this->assertTrue($response->isOk());

        $lastRequest = $index->getClient()->getLastRequest();
        $this->assertInstanceOf(RequestInterface::class, $lastRequest);
        $this->assertSame(
            \sprintf('/%s/_cache/clear', $index->getName()),
            $lastRequest->getUri()->getPath(),
            'Index::clearCache() must target the specific index, not the whole cluster'
        );
    }

    #[Group('functional')]
    public function testFlushTargetsIndexAndForwardsOptions(): void
    {
        $index = $this->_createIndex();

        $response = $index->flush(['force' => true]);

        $this->assertTrue($response->isOk());

        $lastRequest = $index->getClient()->getLastRequest();
        $this->assertInstanceOf(RequestInterface::class, $lastRequest);
        $this->assertSame(
            \sprintf('/%s/_flush', $index->getName()),
            $lastRequest->getUri()->getPath(),
            'Index::flush() must target the specific index, not the whole cluster'
        );
        $this->assertSame('force=true', $lastRequest->getUri()->getQuery());
    }

    private function createVersionedDocument(string $title, int $version, string $versionType): Document
    {
        $document = new Document('1', ['title' => $title]);
        $document->setVersion($version);
        $document->setParam('version_type', $versionType);

        return $document;
    }

    #[Group('functional')]
    public function testNumericAliasName(): void
    {
        $index = $this->_createIndex();
        $index->addAlias('0');

        $this->assertSame(['0'], $index->getAliases());
        $this->assertTrue($index->hasAlias('0'));
    }

    #[Group('functional')]
    public function testAddDocumentWithCreateOpTypeDropsResponseVersionParams(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['title' => 'first']));

        // A fetched document carries response _version/_seq_no/_primary_term, which ES rejects on create
        $doc = $index->getDocument('1');
        $doc->setId('2');
        $doc->setOpType(Document::OP_TYPE_CREATE);

        $this->assertTrue($index->addDocument($doc)->isOk());
        $this->assertSame(['title' => 'first'], $index->getDocument('2')->getData());

        // User-set concurrency control on create is still sent so Elasticsearch reports it
        $userDoc = new Document('3', ['title' => 'third']);
        $userDoc->setOpType(Document::OP_TYPE_CREATE);
        $userDoc->setSequenceNumber(0);
        $userDoc->setPrimaryTerm(1);

        $this->expectException(ClientResponseException::class);
        $this->expectExceptionCode(400);

        $index->addDocument($userDoc);
    }
}
