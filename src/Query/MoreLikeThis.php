<?php

declare(strict_types=1);

namespace Elastica\Query;

use Elastica\Document;
use Elastica\Exception\InvalidException;
use Elastica\Util;

/**
 * More Like This query.
 *
 * @author Raul Martinez, Jr <juneym@gmail.com>
 *
 * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/query-dsl-mlt-query.html
 */
class MoreLikeThis extends AbstractQuery
{
    /**
     * Set fields to which to restrict the mlt query.
     *
     * @param array $fields Field names
     *
     * @return $this
     */
    public function setFields(array $fields): self
    {
        return $this->setParam('fields', $fields);
    }

    /**
     * Set the "like" value.
     *
     * @param array|Document|string $like A document, text, or a list mixing documents, text and raw document definitions
     *
     * @return $this
     */
    public function setLike($like): self
    {
        $this->assertListOrSingleDocument($like, 'Like');

        return $this->setParam('like', $like);
    }

    /**
     * Set the "unlike" value, whose terms are excluded from the query.
     *
     * @param array|Document|string $unlike A document, text, or a list mixing documents, text and raw document definitions
     *
     * @return $this
     */
    public function setUnlike($unlike): self
    {
        $this->assertListOrSingleDocument($unlike, 'Unlike');

        return $this->setParam('unlike', $unlike);
    }

    /**
     * Set boost.
     *
     * @param float $boost Boost value
     *
     * @return $this
     */
    public function setBoost(float $boost = 1.0): self
    {
        return $this->setParam('boost', $boost);
    }

    /**
     * Set max_query_terms.
     *
     * @param int $maxQueryTerms Max query terms value
     *
     * @return $this
     */
    public function setMaxQueryTerms(int $maxQueryTerms = 25): self
    {
        return $this->setParam('max_query_terms', $maxQueryTerms);
    }

    /**
     * Set min term frequency.
     *
     * @return $this
     */
    public function setMinTermFrequency(int $minTermFreq = 2): self
    {
        return $this->setParam('min_term_freq', $minTermFreq);
    }

    /**
     * set min document frequency.
     *
     * @return $this
     */
    public function setMinDocFrequency(int $minDocFreq = 5): self
    {
        return $this->setParam('min_doc_freq', $minDocFreq);
    }

    /**
     * set max document frequency.
     *
     * @return $this
     */
    public function setMaxDocFrequency(int $maxDocFreq = 0): self
    {
        return $this->setParam('max_doc_freq', $maxDocFreq);
    }

    /**
     * Set min word length.
     *
     * @return $this
     */
    public function setMinWordLength(int $minWordLength = 0): self
    {
        return $this->setParam('min_word_length', $minWordLength);
    }

    /**
     * Set max word length.
     *
     * @return $this
     */
    public function setMaxWordLength(int $maxWordLength = 0): self
    {
        return $this->setParam('max_word_length', $maxWordLength);
    }

    /**
     * Set boost terms.
     *
     * @return $this
     */
    public function setBoostTerms(bool $boostTerms = false): self
    {
        return $this->setParam('boost_terms', $boostTerms);
    }

    /**
     * Set analyzer.
     *
     * @return $this
     */
    public function setAnalyzer(string $analyzer): self
    {
        $analyzer = \trim($analyzer);

        return $this->setParam('analyzer', $analyzer);
    }

    /**
     * Set stop words.
     *
     * @return $this
     */
    public function setStopWords(array $stopWords): self
    {
        return $this->setParam('stop_words', $stopWords);
    }

    /**
     * Set minimum_should_match option.
     *
     * @param int|string $minimumShouldMatch
     *
     * @return $this
     */
    public function setMinimumShouldMatch($minimumShouldMatch = '30%'): self
    {
        return $this->setParam('minimum_should_match', $minimumShouldMatch);
    }

    public function toArray(): array
    {
        $array = parent::toArray();

        // Elasticsearch accepts the same items in "unlike" as in "like"
        foreach (['like', 'unlike'] as $name) {
            $value = $this->_params[$name] ?? null;

            if (\is_array($value) && \array_is_list($value)) {
                foreach ($value as $key => $item) {
                    if ($item instanceof Document || \is_array($item)) {
                        $array['more_like_this'][$name][$key] = $this->normalizeLikeDocument(
                            $array['more_like_this'][$name][$key],
                            $item instanceof Document
                        );
                    }
                }
            } elseif (\is_array($value) || $value instanceof Document) {
                $array['more_like_this'][$name] = $this->normalizeLikeDocument(
                    $array['more_like_this'][$name],
                    $value instanceof Document
                );
            }
        }

        return $array;
    }

    /**
     * @param array|Document|string $value
     */
    private function assertListOrSingleDocument($value, string $name): void
    {
        // The only valid non-list array is a single raw document, which needs an ID or a source.
        if (\is_array($value) && !\array_is_list($value) && !isset($value['_id']) && !isset($value['doc']) && !isset($value['_source'])) {
            throw new InvalidException($name.' must be a list or a single document. Use array_values() to reindex the list.');
        }
    }

    private function normalizeLikeDocument(array $document, bool $fromDocument): array
    {
        // Without an index, Elasticsearch falls back to the searched index
        if ('' === ($document['_index'] ?? null)) {
            unset($document['_index']);
        }

        // If _id is provided, perform MLT on an existing document from the index
        // If _source is provided, perform MLT on a document provided as an input
        if ('' !== (string) ($document['_id'] ?? '')) {
            $allowed = ['_index' => 1, '_id' => 1, 'routing' => 1];
            if (!$fromDocument) {
                // Raw documents can have more options. Other keys, like the _source and _score of a search hit, are rejected
                $allowed += ['fields' => 1, 'per_field_analyzer' => 1, 'version' => 1, 'version_type' => 1];
            }

            return \array_intersect_key($document, $allowed);
        }
        if (isset($document['_source'])) {
            // An empty source or one keyed only by field "0" has to be encoded as a JSON object, not as a list
            $document['doc'] = [] === $document['_source'] ? new \stdClass() : Util::listToObject($document['_source']);
            unset($document['_id'], $document['_source'], $document['if_seq_no'], $document['if_primary_term']);
        } elseif (isset($document['doc'])) {
            $document['doc'] = [] === $document['doc'] ? new \stdClass() : Util::listToObject($document['doc']);
        }

        return $document;
    }
}
