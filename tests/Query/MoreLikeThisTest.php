<?php

declare(strict_types=1);

namespace Elastica\Test\Query;

use Elastica\Document;
use Elastica\Exception\InvalidException;
use Elastica\Index;
use Elastica\Mapping;
use Elastica\Query;
use Elastica\Query\BoolQuery;
use Elastica\Query\MoreLikeThis;
use Elastica\Query\Term;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class MoreLikeThisTest extends BaseTest
{
    #[Group('unit')]
    public function testLikeDocumentList(): void
    {
        $stored = new Document('1', ['title' => 'Stored source'], 'articles');
        $artificial = new Document('', ['title' => 'An artificial document'], 'articles');
        $query = new MoreLikeThis();
        $this->assertSame($query, $query->setLike([$stored, $artificial]));

        $expected = ['more_like_this' => ['like' => [
            ['_id' => '1', '_index' => 'articles'],
            ['_index' => 'articles', 'doc' => ['title' => 'An artificial document']],
        ]]];
        $this->assertEquals($expected, $query->toArray());
        $this->assertEquals($expected, $query->toArray());
        $this->assertSame([$stored, $artificial], $query->getParam('like'));
        $this->assertSame(['title' => 'Stored source'], $stored->getData());
    }

    #[Group('unit')]
    public function testMixedLikeListKeepsRawDocumentOptions(): void
    {
        $raw = ['_id' => '2', '_index' => 'articles', 'routing' => 'tenant-42', 'fields' => ['title']];
        $query = new MoreLikeThis();
        $query->setLike(['some text', new Document('1', [], 'articles'), $raw]);

        $this->assertSame([
            'more_like_this' => ['like' => [
                'some text',
                ['_id' => '1', '_index' => 'articles'],
                $raw,
            ]],
        ], $query->toArray());
    }

    #[Group('unit')]
    public function testUnlikeDocument(): void
    {
        $stored = new Document('1', ['title' => 'Stored source'], 'articles');
        $query = new MoreLikeThis();
        $query->setParam('unlike', $stored);

        $expected = ['more_like_this' => ['unlike' => ['_id' => '1', '_index' => 'articles']]];
        $this->assertEquals($expected, $query->toArray());
        $this->assertSame($stored, $query->getParam('unlike'));
        $this->assertSame(['title' => 'Stored source'], $stored->getData());
    }

    #[Group('unit')]
    public function testUnlikeDocumentList(): void
    {
        $raw = ['_id' => '2', '_index' => 'articles', 'routing' => 'tenant-42', 'fields' => ['title']];
        $query = new MoreLikeThis();
        $query->setParam('unlike', [
            'some text',
            new Document('1', [], 'articles'),
            new Document('', ['title' => 'An artificial document']),
            $raw,
        ]);

        $this->assertSame([
            'more_like_this' => ['unlike' => [
                'some text',
                ['_id' => '1', '_index' => 'articles'],
                ['doc' => ['title' => 'An artificial document']],
                $raw,
            ]],
        ], $query->toArray());
    }

    #[Group('functional')]
    public function testSearch(): void
    {
        $client = $this->_getClient();
        $index = new Index($client, 'test');
        $index->create([], [
            'recreate' => true,
        ]);
        $index->getSettings()->setNumberOfReplicas(0);

        $mapping = new Mapping([
            'email' => ['store' => true, 'type' => 'text', 'index' => true],
            'content' => ['store' => true, 'type' => 'text',  'index' => true],
        ]);

        $mapping->setSource(['enabled' => false]);
        $index->setMapping($mapping);

        $doc = new Document('1000', ['email' => 'testemail@gmail.com', 'content' => 'This is a sample post. Hello World Fuzzy Like This!']);
        $index->addDocument($doc);

        $doc = new Document('1001', ['email' => 'nospam@gmail.com', 'content' => 'This is a fake nospam email address for gmail']);
        $index->addDocument($doc);

        // Refresh index
        $index->refresh();

        $mltQuery = new MoreLikeThis();
        $mltQuery->setLike('fake gmail sample');
        $mltQuery->setFields(['email', 'content']);
        $mltQuery->setMaxQueryTerms(3);
        $mltQuery->setMinDocFrequency(1);
        $mltQuery->setMinTermFrequency(1);

        $query = new Query();
        $query->setQuery($mltQuery);

        $resultSet = $index->search($query);
        $resultSet->getResponse()->getData();
        $this->assertEquals(2, $resultSet->count());
    }

    #[Group('functional')]
    public function testSearchByDocument(): void
    {
        $client = $this->_getClient();
        $index = $client->getIndex('elastica_test');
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

        $index->addDocuments([
            new Document('1', ['visible' => true, 'name' => 'bruce wayne batman']),
            new Document('2', ['visible' => true, 'name' => 'bruce wayne']),
            new Document('3', ['visible' => false, 'name' => 'bruce wayne']),
            new Document('4', ['visible' => true, 'name' => 'batman']),
            new Document('5', ['visible' => false, 'name' => 'batman']),
            new Document('6', ['visible' => true, 'name' => 'superman']),
            new Document('7', ['visible' => true, 'name' => 'spiderman']),
        ]);

        $index->refresh();

        $doc = $index->getDocument(1);

        // Return all similar from id
        $mltQuery = new MoreLikeThis();
        $mltQuery->setMinTermFrequency(1);
        $mltQuery->setMinDocFrequency(1);
        $mltQuery->setLike($doc);

        $this->assertEquals(4, $index->count($mltQuery));

        $mltQuery = new MoreLikeThis();
        $mltQuery->setMinTermFrequency(1);
        $mltQuery->setMinDocFrequency(1);
        $mltQuery->setLike($doc);

        // Exclude the terms of documents passed as "unlike"
        $mltQuery->setUnlike($index->getDocument(4));
        $this->assertEquals(2, $index->count($mltQuery));

        $mltQuery->setUnlike([new Document('', ['name' => 'batman'], 'elastica_test')]);
        $this->assertEquals(2, $index->count($mltQuery));

        $mltQuery = new MoreLikeThis();
        $mltQuery->setMinTermFrequency(1);
        $mltQuery->setMinDocFrequency(1);
        $mltQuery->setLike($doc);

        $bool = new BoolQuery();
        $bool->addMust($mltQuery);
        // Return just the visible similar from id
        $filterTerm = new Term();
        $filterTerm->setTerm('visible', true);
        $bool->addFilter($filterTerm);

        $this->assertEquals(2, $index->count($bool));

        // Return all similar from source
        $mltQuery = new MoreLikeThis();
        $mltQuery->setMinTermFrequency(1);
        $mltQuery->setMinDocFrequency(1);
        $mltQuery->setMinimumShouldMatch('100%');
        $mltQuery->setLike(
            $index->getDocument(1)->setId('')
        );

        $this->assertEquals(1, $index->count($mltQuery));
    }

    #[Group('functional')]
    public function testSearchByDocumentList(): void
    {
        $index = $this->_createIndex(null, true, 5);
        $documents = [
            new Document('1', ['name' => 'bruce wayne']),
            new Document('2', ['name' => 'bruce']),
            new Document('3', ['name' => 'superman']),
            new Document('4', ['name' => 'spiderman']),
        ];
        for ($i = 0; $i < 8; ++$i) {
            $documents[] = (new Document('r'.$i, ['name' => 'robin']))->setRouting('tenant-'.$i);
        }
        $index->addDocuments($documents);
        $index->refresh();

        $search = static function (array|Document $like) use ($index): array {
            $query = (new MoreLikeThis())
                ->setFields(['name'])
                ->setMinTermFrequency(1)
                ->setMinDocFrequency(1)
                ->setMinimumShouldMatch(1)
                ->setLike($like)
            ;
            $ids = \array_map(static fn ($result) => $result->getId(), $index->search($query)->getResults());
            \sort($ids);

            return $ids;
        };

        $name = $index->getName();
        $this->assertSame(['2', '3'], $search([new Document('1', [], $name), new Document(null, ['name' => 'superman'], $name)]));

        // Without an index, the searched index is used
        $this->assertSame(['2'], $search([new Document('1')]));
        $this->assertSame(['2'], $search(new Document('1')));

        // Routing is needed to find the liked document on its shard
        $routed = (new Document('r1', [], $name))->setRouting('tenant-1');
        $this->assertCount(7, $search([$routed]));
        $this->assertCount(7, $search($routed));
    }

    #[Group('unit')]
    public function testSetFields(): void
    {
        $query = new MoreLikeThis();

        $fields = ['firstname', 'lastname'];
        $query->setFields($fields);

        $data = $query->toArray();
        $this->assertEquals($fields, $data['more_like_this']['fields']);
    }

    #[Group('unit')]
    public function testSetLike(): void
    {
        $query = new MoreLikeThis();
        $query->setLike(' hello world');

        $data = $query->toArray();
        $this->assertEquals(' hello world', $data['more_like_this']['like']);
    }

    /**
     * @param array<int|string, mixed> $like
     */
    #[Group('unit')]
    #[DataProvider('invalidLikeProvider')]
    public function testSetLikeRejectsNonListArrays(array $like): void
    {
        $query = new MoreLikeThis();
        $query->setLike('existing');

        try {
            $query->setLike($like);
            $this->fail('Expected an InvalidException.');
        } catch (InvalidException $e) {
            $this->assertSame('Like must be a list or a single document. Use array_values() to reindex the list.', $e->getMessage());
        }

        $this->assertSame('existing', $query->getParam('like'));
    }

    /**
     * @return iterable<string, array{array<int|string, mixed>}>
     */
    public static function invalidLikeProvider(): iterable
    {
        yield 'gaps' => [[0 => 'foo', 2 => 'bar']];
        yield 'not starting at zero' => [[1 => 'foo']];
        yield 'string keys' => [['first' => 'foo', 'second' => 'bar']];
        yield 'documents with gaps' => [[1 => new Document('1', [], 'index')]];
    }

    /**
     * @param array<int|string, mixed> $like
     * @param array<int|string, mixed> $expected
     */
    #[Group('unit')]
    #[DataProvider('validLikeProvider')]
    public function testSetLikeAcceptsListsAndRawDocuments(array $like, array $expected): void
    {
        $query = new MoreLikeThis();
        $query->setLike($like);

        $this->assertSame(['more_like_this' => ['like' => $expected]], $query->toArray());
    }

    /**
     * @return iterable<string, array{array<int|string, mixed>, array<int|string, mixed>}>
     */
    public static function validLikeProvider(): iterable
    {
        yield 'empty list' => [[], []];
        yield 'list' => [['foo', 'bar'], ['foo', 'bar']];
        yield 'reindexed list' => [\array_values([0 => 'foo', 2 => 'bar']), ['foo', 'bar']];
        yield 'raw document with an ID' => [['_index' => 'index', '_id' => '1'], ['_index' => 'index', '_id' => '1']];
        yield 'raw document with a doc' => [['_index' => 'index', 'doc' => ['foo' => 'bar']], ['_index' => 'index', 'doc' => ['foo' => 'bar']]];
        yield 'raw document with a source' => [['_index' => 'index', '_source' => ['foo' => 'bar']], ['_index' => 'index', 'doc' => ['foo' => 'bar']]];
        yield 'raw document with options' => [
            ['_index' => 'index', '_id' => '1', 'fields' => ['title']],
            ['_index' => 'index', '_id' => '1', 'fields' => ['title']],
        ];
        yield 'list containing raw document with a source' => [
            [['_index' => 'index', '_source' => ['foo' => 'bar']]],
            [['_index' => 'index', 'doc' => ['foo' => 'bar']]],
        ];
    }

    #[Group('unit')]
    public function testSetUnlike(): void
    {
        $query = new MoreLikeThis();
        $this->assertSame($query, $query->setUnlike('hello world'));

        $this->assertSame(['more_like_this' => ['unlike' => 'hello world']], $query->toArray());
    }

    #[Group('unit')]
    public function testSetUnlikeAcceptsDocument(): void
    {
        $document = new Document('1', [], 'index');
        $query = new MoreLikeThis();
        $query->setUnlike($document);

        $this->assertSame($document, $query->getParam('unlike'));
        $this->assertSame(['more_like_this' => ['unlike' => ['_id' => '1', '_index' => 'index']]], $query->toArray());
    }

    /**
     * @param array<int|string, mixed> $unlike
     */
    #[Group('unit')]
    #[DataProvider('invalidLikeProvider')]
    public function testSetUnlikeRejectsNonListArrays(array $unlike): void
    {
        $query = new MoreLikeThis();
        $query->setUnlike('existing');

        try {
            $query->setUnlike($unlike);
            $this->fail('Expected an InvalidException.');
        } catch (InvalidException $e) {
            $this->assertSame('Unlike must be a list or a single document. Use array_values() to reindex the list.', $e->getMessage());
        }

        $this->assertSame('existing', $query->getParam('unlike'));
    }

    /**
     * @param array<int|string, mixed> $unlike
     * @param array<int|string, mixed> $expected
     */
    #[Group('unit')]
    #[DataProvider('validLikeProvider')]
    public function testSetUnlikeAcceptsListsAndRawDocuments(array $unlike, array $expected): void
    {
        $query = new MoreLikeThis();
        $query->setUnlike($unlike);

        $this->assertSame(['more_like_this' => ['unlike' => $expected]], $query->toArray());
    }

    #[Group('unit')]
    public function testSetBoost(): void
    {
        $query = new MoreLikeThis();

        $boost = 1.3;
        $query->setBoost($boost);

        $this->assertEquals($boost, $query->getParam('boost'));
    }

    #[Group('unit')]
    public function testSetMaxQueryTerms(): void
    {
        $query = new MoreLikeThis();

        $max = 3;
        $query->setMaxQueryTerms($max);

        $this->assertEquals($max, $query->getParam('max_query_terms'));
    }

    #[Group('unit')]
    public function testSetMinimumShouldMatch(): void
    {
        $query = new MoreLikeThis();

        $match = '80%';
        $query->setMinimumShouldMatch($match);

        $this->assertEquals($match, $query->getParam('minimum_should_match'));
    }

    #[Group('unit')]
    public function testSetMinDocFrequency(): void
    {
        $query = new MoreLikeThis();

        $freq = 2;
        $query->setMinDocFrequency($freq);

        $this->assertEquals($freq, $query->getParam('min_doc_freq'));
    }

    #[Group('unit')]
    public function testSetMaxDocFrequency(): void
    {
        $query = new MoreLikeThis();

        $freq = 2;
        $query->setMaxDocFrequency($freq);

        $this->assertEquals($freq, $query->getParam('max_doc_freq'));
    }

    #[Group('unit')]
    public function testSetMinWordLength(): void
    {
        $query = new MoreLikeThis();

        $length = 4;
        $query->setMinWordLength($length);

        $this->assertEquals($length, $query->getParam('min_word_length'));
    }

    #[Group('unit')]
    public function testSetMaxWordLength(): void
    {
        $query = new MoreLikeThis();

        $length = 5;
        $query->setMaxWordLength($length);

        $this->assertEquals($length, $query->getParam('max_word_length'));
    }

    #[Group('unit')]
    public function testSetBoostTerms(): void
    {
        $query = new MoreLikeThis();

        $boost = false;
        $query->setBoostTerms($boost);

        $this->assertEquals($boost, $query->getParam('boost_terms'));
    }

    #[Group('unit')]
    public function testSetAnalyzer(): void
    {
        $query = new MoreLikeThis();

        $analyzer = 'UpperCase';
        $query->setAnalyzer($analyzer);

        $this->assertEquals($analyzer, $query->getParam('analyzer'));
    }

    #[Group('unit')]
    public function testSetStopWords(): void
    {
        $query = new MoreLikeThis();

        $stopWords = ['no', 'yes', 'test'];
        $query->setStopWords($stopWords);

        $this->assertEquals($stopWords, $query->getParam('stop_words'));
    }

    #[Group('unit')]
    public function testToArrayForId(): void
    {
        $query = new MoreLikeThis();
        $query->setLike(new Document('1', [], 'index'));

        $data = $query->toArray();

        $this->assertEquals(
            ['more_like_this' => [
                'like' => [
                    '_id' => '1',
                    '_index' => 'index',
                ],
            ],
            ],
            $data
        );
    }

    #[Group('unit')]
    public function testToArrayForIdZero(): void
    {
        $query = new MoreLikeThis();
        $query->setLike(new Document('0', [], 'index'));

        $this->assertEquals(
            ['more_like_this' => ['like' => ['_id' => '0', '_index' => 'index']]],
            $query->toArray()
        );
    }

    #[Group('unit')]
    public function testToArrayForEmptySource(): void
    {
        $expected = '{"more_like_this":{"like":{"_index":"index","doc":{}}}}';

        foreach ([
            ['_index' => 'index', '_source' => []],
            ['_index' => 'index', 'doc' => []],
            new Document(null, [], 'index'),
        ] as $like) {
            $query = (new MoreLikeThis())->setLike($like);

            $this->assertSame($expected, \json_encode($query->toArray(), \JSON_THROW_ON_ERROR));
        }
    }

    #[Group('unit')]
    public function testToArrayForFieldZeroDocument(): void
    {
        $expected = '{"more_like_this":{"like":{"_index":"index","doc":{"0":"batman"}}}}';

        foreach ([
            new Document(null, ['0' => 'batman'], 'index'),
            ['_index' => 'index', '_source' => ['0' => 'batman']],
            ['_index' => 'index', 'doc' => ['0' => 'batman']],
        ] as $like) {
            $query = (new MoreLikeThis())->setLike($like);

            $this->assertSame($expected, \json_encode($query->toArray(), \JSON_THROW_ON_ERROR));
        }

        $listQuery = (new MoreLikeThis())->setUnlike([
            new Document(null, ['0' => 'batman'], 'index'),
            ['_index' => 'index', 'doc' => ['0' => 'batman']],
        ]);

        $this->assertSame(
            '{"more_like_this":{"unlike":[{"_index":"index","doc":{"0":"batman"}},{"_index":"index","doc":{"0":"batman"}}]}}',
            \json_encode($listQuery->toArray(), \JSON_THROW_ON_ERROR)
        );
    }

    #[Group('functional')]
    public function testSearchByRawSearchHit(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['title' => 'batman returns']),
            new Document('2', ['title' => 'batman returns']),
        ]);
        $index->refresh();

        $hit = $index->search('_id:1')->getResponse()->getData()['hits']['hits'][0];
        $this->assertArrayHasKey('_source', $hit);

        $query = (new MoreLikeThis())
            ->setFields(['title'])
            ->setMinTermFrequency(1)
            ->setMinDocFrequency(1)
        ;

        foreach ([$hit, [$hit]] as $like) {
            $results = $index->search($query->setLike($like));

            $this->assertSame(1, $results->count());
            $this->assertSame('2', $results[0]->getId());
        }
    }

    #[Group('functional')]
    public function testSearchByFieldZeroDocument(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['0' => 'batman']));
        $index->refresh();

        $query = (new MoreLikeThis())
            ->setFields(['0'])
            ->setMinTermFrequency(1)
            ->setMinDocFrequency(1)
            ->setLike(new Document(null, ['0' => 'batman'], $index->getName()))
        ;

        $this->assertSame(1, $index->search($query)->count());
    }

    #[Group('functional')]
    public function testSearchByEmptyDocument(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['name' => 'batman']));
        $index->refresh();
        $name = $index->getName();

        foreach ([['_index' => $name, '_source' => []], new Document(null, [], $name)] as $like) {
            $query = (new MoreLikeThis())->setFields(['name'])->setLike($like);

            $this->assertSame(0, $index->search($query)->count());
        }
    }

    #[Group('unit')]
    public function testToArrayForSource(): void
    {
        $query = new MoreLikeThis();
        $query->setLike(new Document('', ['Foo' => 'Bar'], 'index'));

        $data = $query->toArray();

        $this->assertEquals(
            ['more_like_this' => [
                'like' => [
                    '_index' => 'index',
                    'doc' => [
                        'Foo' => 'Bar',
                    ],
                ],
            ],
            ],
            $data
        );
    }
}
