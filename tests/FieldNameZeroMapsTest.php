<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Aggregation\TopHits;
use Elastica\Document;
use Elastica\JSON;
use Elastica\Mapping;
use Elastica\Query;
use Elastica\Query\InnerHits;
use Elastica\Query\QueryString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * PHP turns the array key "0" into the integer 0, so a map keyed only by a field named "0" looks like a list.
 *
 * @internal
 */
class FieldNameZeroMapsTest extends Base
{
    #[Group('unit')]
    #[DataProvider('searchBodyProvider')]
    public function testSearchBody(array $params, string $expected): void
    {
        $query = new Query();
        $topHits = new TopHits('top');
        $innerHits = new InnerHits();
        foreach ($params as $key => $value) {
            $query->setParam($key, $value);
            $topHits->setParam($key, $value);
            $innerHits->setParam($key, $value);
        }

        $array = $query->toArray();
        unset($array['query']);

        $this->assertSame($expected, JSON::stringify($array));
        $this->assertSame($expected, JSON::stringify($topHits->toArray()['top_hits']));
        $this->assertSame($expected, JSON::stringify($innerHits->toArray()));
    }

    public static function searchBodyProvider(): iterable
    {
        yield 'sort entry' => [['sort' => [['0' => 'asc']]], '{"sort":[{"0":"asc"}]}'];
        yield 'sort entry with options' => [['sort' => [['0' => ['order' => 'asc']], '_score']], '{"sort":[{"0":{"order":"asc"}},"_score"]}'];
        yield 'geo distance sort entry' => [['sort' => [['_geo_distance' => ['0' => '52,13']]]], '{"sort":[{"_geo_distance":{"0":"52,13"}}]}'];
        yield 'geo distance sort' => [['sort' => ['_geo_distance' => ['0' => '52,13']]], '{"sort":{"_geo_distance":{"0":"52,13"}}}'];
        yield 'sort list stays a list' => [['sort' => ['title', '_score']], '{"sort":["title","_score"]}'];
        yield 'highlight field without options' => [['highlight' => ['fields' => ['0' => new \stdClass()]]], '{"highlight":{"fields":{"0":{}}}}'];
        yield 'highlight field with empty array' => [['highlight' => ['fields' => ['0' => []]]], '{"highlight":{"fields":{"0":[]}}}'];
        yield 'highlight field with options' => [['highlight' => ['fields' => ['0' => ['fragment_size' => 50]]]], '{"highlight":{"fields":{"0":{"fragment_size":50}}}}'];
        yield 'highlight field with a list option' => [['highlight' => ['fields' => ['0' => ['matched_fields' => ['a']]]]], '{"highlight":{"fields":{"0":{"matched_fields":["a"]}}}}'];
        yield 'highlight fields list stays a list' => [
            ['highlight' => ['fields' => [['title' => new \stdClass()], ['body' => ['fragment_size' => 50]]]]],
            '{"highlight":{"fields":[{"title":{}},{"body":{"fragment_size":50}}]}}',
        ];
        yield 'highlight field inside a fields list' => [
            ['highlight' => ['fields' => [['0' => new \stdClass()]]]],
            '{"highlight":{"fields":[{"0":{}}]}}',
        ];
        yield 'highlight field names stay a list' => [['highlight' => ['fields' => ['title', 'body']]], '{"highlight":{"fields":["title","body"]}}'];
    }

    #[Group('unit')]
    public function testAddSort(): void
    {
        // @phpstan-ignore argument.type (PHP turns the key "0" into an integer)
        $query = (new Query())->addSort(['0' => 'asc']);

        $this->assertStringContainsString('"sort":[{"0":"asc"}]', JSON::stringify($query->toArray()));
    }

    #[Group('unit')]
    public function testRuntimeMappings(): void
    {
        $query = new Query();
        $query->setParam('runtime_mappings', ['0' => ['type' => 'keyword']]);

        $this->assertStringContainsString('"runtime_mappings":{"0":{"type":"keyword"}}', JSON::stringify($query->toArray()));
    }

    #[Group('unit')]
    public function testMapping(): void
    {
        $field = ['0' => ['type' => 'keyword']];
        $mapping = new Mapping([
            '0' => ['type' => 'text', 'fields' => $field],
        ]);
        $mapping->setParam('runtime', $field);

        $this->assertSame(
            '{"properties":{"0":{"type":"text","fields":{"0":{"type":"keyword"}}}},"runtime":{"0":{"type":"keyword"}}}',
            JSON::stringify($mapping->toArray())
        );
    }

    #[Group('unit')]
    public function testNestedMappingPropertiesAndLists(): void
    {
        $mapping = new Mapping(['user' => ['type' => 'nested', 'properties' => ['0' => ['type' => 'keyword', 'copy_to' => ['all']]]]]);
        $mapping->setParam('dynamic_templates', [['strings' => ['mapping' => ['type' => 'keyword']]]]);

        $this->assertSame(
            '{"properties":{"user":{"type":"nested","properties":{"0":{"type":"keyword","copy_to":["all"]}}}},"dynamic_templates":[{"strings":{"mapping":{"type":"keyword"}}}]}',
            JSON::stringify($mapping->toArray())
        );
    }

    #[Group('unit')]
    public function testObjectsAreSentAsTheyAre(): void
    {
        $mapping = new Mapping(['title' => (object) ['type' => 'text']]);
        $query = new Query();
        $query->setParam('highlight', (object) ['fields' => (object) ['title' => new \stdClass()]]);

        $this->assertSame('{"properties":{"title":{"type":"text"}}}', JSON::stringify($mapping->toArray()));
        $this->assertStringContainsString('"highlight":{"fields":{"title":{}}}', JSON::stringify($query->toArray()));
    }

    #[Group('functional')]
    public function testMappingSortAndHighlightAgainstElasticsearch(): void
    {
        $index = $this->_createIndex();
        $index->setMapping(new Mapping(['0' => ['type' => 'keyword']]));
        $index->addDocument(new Document('1', ['0' => 'ruflin', 'title' => 'test']));
        $index->refresh();

        $query = new Query(new QueryString('0:ruflin'));
        // @phpstan-ignore argument.type (PHP turns the key "0" into an integer)
        $query->addSort(['0' => 'asc']);
        $query->setHighlight(['fields' => ['0' => new \stdClass()]]);
        $query->setParam('runtime_mappings', ['0' => ['type' => 'keyword']]);

        $results = $index->search($query)->getResults();

        $this->assertCount(1, $results);
        $this->assertSame(['<em>ruflin</em>'], $results[0]->getHighlights()['0']);
    }
}
