<?php

declare(strict_types=1);

namespace Elastica\Test\Query;

use Elastica\Document;
use Elastica\JSON;
use Elastica\Query\AbstractQuery;
use Elastica\Query\FunctionScore;
use Elastica\Query\Fuzzy;
use Elastica\Query\GeoBoundingBox;
use Elastica\Query\GeoPolygon;
use Elastica\Query\GeoShapePreIndexed;
use Elastica\Query\GeoShapeProvided;
use Elastica\Query\MatchPhrase;
use Elastica\Query\MatchPhrasePrefix;
use Elastica\Query\MatchQuery;
use Elastica\Query\Prefix;
use Elastica\Query\Regexp;
use Elastica\Query\SpanTerm;
use Elastica\Query\Term;
use Elastica\Query\Terms;
use Elastica\Query\TermsSet;
use Elastica\Query\Wildcard;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * PHP turns the field name "0" into an integer key, which json_encode() would write as a list.
 *
 * @internal
 */
class FieldNameZeroTest extends BaseTest
{
    #[Group('unit')]
    #[DataProvider('provideQueries')]
    public function testSerializesFieldAsObjectKey(AbstractQuery $query, string $expected): void
    {
        $this->assertSame($expected, JSON::stringify($query->toArray()));
    }

    public static function provideQueries(): iterable
    {
        yield 'term' => [new Term(['0' => 'x']), '{"term":{"0":"x"}}'];
        yield 'terms' => [new Terms('0', ['x']), '{"terms":{"0":["x"]}}'];
        yield 'terms_set' => [new TermsSet('0', ['x'], 1), '{"terms_set":{"0":{"terms":["x"],"minimum_should_match":1}}}'];
        yield 'match' => [new MatchQuery('0', 'x'), '{"match":{"0":"x"}}'];
        yield 'match_phrase' => [new MatchPhrase('0', 'x'), '{"match_phrase":{"0":"x"}}'];
        yield 'match_phrase_prefix' => [new MatchPhrasePrefix('0', 'x'), '{"match_phrase_prefix":{"0":"x"}}'];
        yield 'prefix' => [new Prefix(['0' => 'x']), '{"prefix":{"0":"x"}}'];
        yield 'wildcard' => [new Wildcard('0', 'x'), '{"wildcard":{"0":{"value":"x","boost":1.0}}}'];
        yield 'regexp' => [new Regexp('0', 'x'), '{"regexp":{"0":{"value":"x","boost":1.0}}}'];
        yield 'fuzzy' => [new Fuzzy('0', 'x'), '{"fuzzy":{"0":{"value":"x"}}}'];
        yield 'span_term' => [new SpanTerm(['0' => 'x']), '{"span_term":{"0":"x"}}'];
        yield 'function_score decay' => [
            (new FunctionScore())->addDecayFunction(FunctionScore::DECAY_GAUSS, '0', 1, 2),
            '{"function_score":{"functions":[{"gauss":{"0":{"origin":1,"scale":2}}}]}}',
        ];
        yield 'function_score addFunction decay' => [
            (new FunctionScore())->addFunction(FunctionScore::DECAY_GAUSS, ['0' => ['origin' => 1, 'scale' => 2]]),
            '{"function_score":{"functions":[{"gauss":{"0":{"origin":1,"scale":2}}}]}}',
        ];
        yield 'geo_bounding_box' => [
            new GeoBoundingBox('0', ['1,2', '3,4']),
            '{"geo_bounding_box":{"0":{"top_left":"1,2","bottom_right":"3,4"}}}',
        ];
        yield 'geo_polygon' => [new GeoPolygon('0', ['1,2']), '{"geo_polygon":{"0":{"points":["1,2"]}}}'];
        yield 'geo_shape provided' => [
            new GeoShapeProvided('0', [[1, 2], [3, 4]]),
            '{"geo_shape":{"0":{"shape":{"type":"envelope","coordinates":[[1,2],[3,4]]},"relation":"intersects"}}}',
        ];
        yield 'geo_shape pre-indexed' => [
            new GeoShapePreIndexed('0', '1', 'shapes', 'location'),
            '{"geo_shape":{"0":{"indexed_shape":{"id":"1","index":"shapes","path":"location"},"relation":"intersects"}}}',
        ];
    }

    #[Group('functional')]
    public function testQueryOnFieldNameZero(): void
    {
        $index = $this->_createIndex();
        $index->addDocuments([
            new Document('1', ['0' => 'ruflin', 'id' => 1]),
            new Document('2', ['0' => 'someone', 'id' => 2]),
        ]);
        $index->refresh();

        $this->assertSame(1, $index->search(new MatchQuery('0', 'ruflin'))->getTotalHits());
    }
}
