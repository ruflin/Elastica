<?php

declare(strict_types=1);

namespace Elastica\Test\Query;

use Elastica\Document;
use Elastica\JSON;
use Elastica\Query;
use Elastica\Query\MatchPhrase;
use Elastica\Query\MatchQuery;
use Elastica\Query\QueryString;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class HighlightTest extends BaseTest
{
    #[Group('functional')]
    public function testHightlightSearch(): void
    {
        $index = $this->_createIndex();

        $phrase = 'My name is ruflin';

        $index->addDocuments([
            new Document('1', ['id' => 1, 'phrase' => $phrase, 'username' => 'hanswurst', 'test' => ['2', '3', '5']]),
            new Document('2', ['id' => 2, 'phrase' => $phrase, 'username' => 'peter', 'test' => ['2', '3', '5']]),
        ]);

        $matchQuery = new MatchPhrase('phrase', 'ruflin');
        $query = new Query($matchQuery);
        $query->setHighlight([
            'pre_tags' => ['<em class="highlight">'],
            'post_tags' => ['</em>'],
            'fields' => [
                'phrase' => [
                    'fragment_size' => 200,
                    'number_of_fragments' => 1,
                ],
            ],
        ]);

        $index->refresh();

        $resultSet = $index->search($query);

        foreach ($resultSet as $result) {
            $highlight = $result->getHighlights();
            $this->assertEquals(['phrase' => [0 => 'My name is <em class="highlight">ruflin</em>']], $highlight);
        }
        $this->assertEquals(2, $resultSet->count());
    }

    #[Group('unit')]
    #[DataProvider('addHighlightProvider')]
    public function testAddHighlight(array $highlights, string $expected): void
    {
        $query = new Query();
        foreach ($highlights as $highlight) {
            $query->addHighlight($highlight);
        }

        $this->assertSame($expected, JSON::stringify($query->toArray()['highlight']));
    }

    public static function addHighlightProvider(): iterable
    {
        yield 'single call' => [
            [['fields' => ['title' => new \stdClass()]]],
            '{"fields":{"title":{}}}',
        ];
        yield 'object argument' => [
            [(object) ['fields' => ['title' => new \stdClass()]]],
            '{"fields":{"title":{}}}',
        ];
        yield 'fields are combined' => [
            [['fields' => ['title' => new \stdClass()]], ['fields' => ['body' => ['fragment_size' => 50]]]],
            '{"fields":{"title":{},"body":{"fragment_size":50}}}',
        ];
        yield 'later field options win' => [
            [['fields' => ['title' => ['fragment_size' => 50]]], ['fields' => ['title' => ['fragment_size' => 60]]]],
            '{"fields":{"title":{"fragment_size":60}}}',
        ];
        yield 'later argument wins' => [
            [['pre_tags' => ['<a>', '<b>']], ['pre_tags' => ['<c>']]],
            '{"pre_tags":["<c>"]}',
        ];
        yield 'fields named "0" and "1"' => [
            [['fields' => ['0' => new \stdClass()]], ['fields' => ['1' => new \stdClass()]]],
            '{"fields":{"0":{},"1":{}}}',
        ];
        yield 'fields object' => [
            [['fields' => (object) ['title' => new \stdClass()]], ['fields' => ['body' => new \stdClass()]]],
            '{"fields":{"title":{},"body":{}}}',
        ];
        yield 'fields lists' => [
            [['fields' => [['title' => new \stdClass()]]], ['fields' => [['body' => new \stdClass()]]]],
            '{"fields":[{"title":{}},{"body":{}}]}',
        ];
        yield 'fields list and map' => [
            [['fields' => [['title' => new \stdClass()]]], ['fields' => ['body' => new \stdClass()]]],
            '{"fields":[{"title":{}},{"body":{}}]}',
        ];
        yield 'field map with highlight_query object' => [
            [
                ['fields' => ['title' => ['highlight_query' => new MatchQuery('title', 'ruflin')]]],
                ['fields' => ['body' => new \stdClass()]],
            ],
            '{"fields":{"title":{"highlight_query":{"match":{"title":"ruflin"}}},"body":{}}}',
        ];
        yield 'field map with empty array option' => [
            [
                ['fields' => ['title' => ['pre_tags' => []]]],
                ['fields' => ['body' => new \stdClass()]],
            ],
            '{"fields":{"title":{"pre_tags":[]},"body":{}}}',
        ];
        yield 'fields named "0" and "1" with highlight_query' => [
            [
                ['fields' => ['0' => ['fragment_size' => 50]]],
                ['fields' => ['1' => ['highlight_query' => new MatchQuery('1', 'ruflin')]]],
            ],
            '{"fields":{"0":{"fragment_size":50},"1":{"highlight_query":{"match":{"1":"ruflin"}}}}}',
        ];
    }

    #[Group('unit')]
    public function testAddHighlightToExistingHighlight(): void
    {
        $query = (new Query())
            ->setHighlight(['fields' => ['title' => new \stdClass()]])
            ->addHighlight(['order' => 'score'])
            ->addHighlight([])
        ;

        $this->assertSame('{"fields":{"title":{}},"order":"score"}', JSON::stringify($query->toArray()['highlight']));
    }

    #[Group('functional')]
    public function testAddHighlightSearch(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([new Document('1', ['title' => 'ruflin', 'body' => 'ruflin'])]);
        $index->refresh();

        $query = (new Query(new QueryString('ruflin')))
            ->addHighlight(['fields' => ['title' => new \stdClass()]])
            ->addHighlight(['fields' => ['body' => new \stdClass()]])
        ;

        $highlights = $index->search($query)[0]->getHighlights();

        $this->assertEquals(['title' => ['<em>ruflin</em>'], 'body' => ['<em>ruflin</em>']], $highlights);
    }

    #[Group('functional')]
    public function testAddHighlightWithHighlightQuerySearch(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([new Document('1', ['title' => 'ruflin', 'body' => 'elastica'])]);
        $index->refresh();

        $query = (new Query(new QueryString('ruflin')))
            ->addHighlight(['fields' => ['title' => ['highlight_query' => new MatchQuery('title', 'ruflin')]]])
            ->addHighlight(['fields' => ['body' => new \stdClass()]])
        ;

        $highlights = $index->search($query)[0]->getHighlights();

        $this->assertEquals(['title' => ['<em>ruflin</em>']], $highlights);
    }
}
