<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Aggregation\AdjacencyMatrix;
use Elastica\Aggregation\BucketScript;
use Elastica\Aggregation\BucketSort;
use Elastica\Aggregation\Composite;
use Elastica\Aggregation\DateHistogram;
use Elastica\Aggregation\Filter;
use Elastica\Aggregation\Filters;
use Elastica\Aggregation\Histogram;
use Elastica\Aggregation\Max;
use Elastica\Aggregation\Terms;
use Elastica\ArrayableInterface;
use Elastica\Document;
use Elastica\JSON;
use Elastica\Query;
use Elastica\Query\InnerHits;
use Elastica\Query\MatchAll;
use Elastica\Suggest;
use Elastica\Suggest\Term as SuggestTerm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * PHP turns the name "0" into an integer key, which json_encode() would write as a list.
 *
 * @internal
 */
class NameZeroTest extends Base
{
    #[Group('unit')]
    #[DataProvider('provideObjects')]
    public function testSerializesNameAsObjectKey(ArrayableInterface $object, string $expected): void
    {
        $this->assertSame($expected, JSON::stringify($object->toArray()));
    }

    public static function provideObjects(): iterable
    {
        $max = (new Max('0'))->setField('price');
        $maxJson = '{"0":{"max":{"field":"price"}}}';

        yield 'aggregation' => [
            (new Query(new MatchAll()))->addAggregation($max),
            '{"query":{"match_all":{}},"aggs":'.$maxJson.'}',
        ];
        yield 'sub-aggregation' => [
            (new Terms('t'))->setField('color')->addAggregation($max),
            '{"terms":{"field":"color"},"aggs":'.$maxJson.'}',
        ];
        yield 'filter sub-aggregation' => [
            (new Filter('f', new MatchAll()))->addAggregation($max),
            '{"filter":{"match_all":{}},"aggs":'.$maxJson.'}',
        ];
        yield 'suggestion' => [
            new Suggest(new SuggestTerm('0', 'f')),
            '{"suggest":{"0":{"term":{"field":"f"}}}}',
        ];
        yield 'query suggestion' => [
            Query::create(new Suggest(new SuggestTerm('0', 'f'))),
            '{"suggest":{"0":{"term":{"field":"f"}}}}',
        ];
        yield 'filters' => [
            (new Filters('f'))->addFilter(new MatchAll(), '0'),
            '{"filters":{"filters":{"0":{"match_all":{}}}}}',
        ];
        yield 'anonymous filters stay a list' => [
            (new Filters('f'))->addFilter(new MatchAll()),
            '{"filters":{"filters":[{"match_all":{}}]}}',
        ];
        yield 'adjacency_matrix' => [
            (new AdjacencyMatrix('a'))->addFilter(new MatchAll(), '0'),
            '{"adjacency_matrix":{"filters":{"0":{"match_all":{}}}}}',
        ];
        yield 'composite source and after' => [
            (new Composite('c'))->addSource((new Terms('0'))->setField('color'))->addAfter(['0' => 'red']),
            '{"composite":{"sources":[{"0":{"terms":{"field":"color"}}}],"after":{"0":"red"}}}',
        ];
        yield 'terms order' => [
            (new Terms('t'))->setField('color')->setOrder('0', 'desc'),
            '{"terms":{"field":"color","order":{"0":"desc"}}}',
        ];
        yield 'terms orders' => [
            (new Terms('t'))->setField('color')->setOrders([['0' => 'desc'], ['_key' => 'asc']]),
            '{"terms":{"field":"color","order":[{"0":"desc"},{"_key":"asc"}]}}',
        ];
        yield 'histogram order' => [
            (new Histogram('h', 'price', 1))->setOrder('0', 'desc'),
            '{"histogram":{"field":"price","interval":1,"order":{"0":"desc"}}}',
        ];
        yield 'date_histogram order' => [
            (new DateHistogram('d', 'date', 'day'))->setOrder('0', 'desc'),
            '{"date_histogram":{"field":"date","calendar_interval":"day","order":{"0":"desc"}}}',
        ];
        yield 'buckets_path variable' => [
            new BucketScript('b', ['0' => 'max'], "params['0']"),
            '{"bucket_script":{"buckets_path":{"0":"max"},"script":"params[\'0\']"}}',
        ];
        yield 'bucket_sort' => [
            (new BucketSort('s'))->addSort('0', 'desc'),
            '{"bucket_sort":{"sort":[{"0":{"order":"desc"}}]}}',
        ];
        yield 'query round-trip with aggregation named "0"' => [
            new Query((new Query(new MatchAll()))->addAggregation($max)->toArray()),
            '{"query":{"match_all":{}},"aggs":'.$maxJson.'}',
        ];
        yield 'query round-trip with suggestion named "0"' => [
            new Query(Query::create(new Suggest(new SuggestTerm('0', 'f')))->toArray()),
            '{"suggest":{"0":{"term":{"field":"f"}}},"query":{"match_all":{}}}',
        ];
        yield 'terms orders with object entry second' => [
            (new Terms('t'))->setField('color')->setOrders([['0' => 'desc'], (object) ['_key' => 'asc']]),
            '{"terms":{"field":"color","order":[{"0":"desc"},{"_key":"asc"}]}}',
        ];
        yield 'terms orders with object entry first' => [
            (new Terms('t'))->setField('color')->setOrders([(object) ['0' => 'desc'], ['1' => 'asc']]),
            '{"terms":{"field":"color","order":[{"0":"desc"},{"1":"asc"}]}}',
        ];
        yield 'inner_hits with stdClass params' => [
            (new InnerHits())->setParam('0', 'x'),
            '{"0":"x"}',
        ];
    }

    #[Group('functional')]
    public function testSearchWithNameZero(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['color' => 'red', 'price' => 5]));
        $index->refresh();

        $terms = (new Terms('colors'))->setField('color.keyword')->setOrder('0', 'desc');
        $terms->addAggregation((new Max('0'))->setField('price'));
        $terms->addAggregation(new BucketScript('script', ['0' => '0'], "params['0'] * 2"));

        $composite = (new Composite('composite'))->addSource((new Terms('0'))->setField('color.keyword'));

        $query = new Query(new MatchAll());
        $query->addAggregation($terms);
        $query->addAggregation((new Filters('filters'))->addFilter(new MatchAll(), '0'));
        $query->addAggregation($composite);
        $query->setSuggest(new Suggest((new SuggestTerm('0', 'color'))->setText('rad')));

        $resultSet = $index->search($query);

        $this->assertEquals(5, $resultSet->getAggregation('colors')['buckets'][0]['0']['value']);
        $this->assertEquals(10, $resultSet->getAggregation('colors')['buckets'][0]['script']['value']);
        $this->assertSame(1, $resultSet->getAggregation('filters')['buckets']['0']['doc_count']);
        $this->assertSame(['0' => 'red'], $resultSet->getAggregation('composite')['buckets'][0]['key']);
        $this->assertArrayHasKey('0', $resultSet->getSuggests());
    }

    #[Group('functional')]
    public function testSearchWithSingleAggregationNamedZero(): void
    {
        $index = $this->_createIndex();
        $index->addDocument(new Document('1', ['price' => 5]));
        $index->refresh();

        $query = (new Query(new MatchAll()))->addAggregation((new Max('0'))->setField('price'));

        $this->assertEquals(5, $index->search($query)->getAggregation('0')['value']);
    }
}
