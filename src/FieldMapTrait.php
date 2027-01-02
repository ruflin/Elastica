<?php

declare(strict_types=1);

namespace Elastica;

/**
 * PHP turns the array key "0" into the integer 0, so a map keyed only by a field named "0" is a list
 * and would be encoded as a JSON list. These methods turn such maps into objects and keep real lists.
 *
 * @internal
 */
trait FieldMapTrait
{
    /**
     * Handles the field maps of a search request body: sort, highlight fields and runtime mappings.
     */
    private function _keepSearchFieldMaps(array $body): array
    {
        if (\is_array($body['sort'] ?? null)) {
            foreach ($body['sort'] as $key => $sort) {
                // An array inside the sort list is always keyed by field name.
                if (\is_array($sort)) {
                    $body['sort'][$key] = $this->_toJsonObject($this->_keepGeoDistanceSort($sort));
                }
            }

            $body['sort'] = $this->_keepGeoDistanceSort($body['sort']);
        }

        if (\is_array($body['highlight'] ?? null) && \is_array($body['highlight']['fields'] ?? null)) {
            $body['highlight']['fields'] = $this->_keepHighlightFields($body['highlight']['fields']);
        }

        if (\is_array($body['runtime_mappings'] ?? null)) {
            $body['runtime_mappings'] = $this->_keepFieldDefinitions($body['runtime_mappings']);
        }

        return $body;
    }

    /**
     * Handles a map of field name to field definition, including sub fields.
     *
     * @return array|\stdClass
     */
    private function _keepFieldDefinitions(array $fields)
    {
        foreach ($fields as $name => $definition) {
            // Definitions given as objects are sent as they are.
            if (!\is_array($definition)) {
                continue;
            }

            foreach (['properties', 'fields'] as $key) {
                if (\is_array($definition[$key] ?? null)) {
                    $fields[$name][$key] = $this->_keepFieldDefinitions($definition[$key]);
                }
            }
        }

        return $this->_toJsonObject($fields);
    }

    private function _keepGeoDistanceSort(array $sort): array
    {
        if (\is_array($sort['_geo_distance'] ?? null)) {
            $sort['_geo_distance'] = $this->_toJsonObject($sort['_geo_distance']);
        }

        return $sort;
    }

    /**
     * Highlight fields are either a map of field name to options, or a list of such single field maps.
     *
     * @return array|\stdClass
     */
    private function _keepHighlightFields(array $fields)
    {
        if ($this->_isHighlightFieldList($fields)) {
            return \array_map(fn ($field) => \is_array($field) ? $this->_toJsonObject($field) : $field, $fields);
        }

        return $this->_toJsonObject($fields);
    }

    private function _mergeHighlightFields(array $current, array $added): array
    {
        $currentIsList = $this->_isHighlightFieldList($current);
        $addedIsList = $this->_isHighlightFieldList($added);

        // array_replace keeps the key of a field named "0", which array_merge would renumber
        if (!$currentIsList && !$addedIsList) {
            return \array_replace($current, $added);
        }

        return \array_merge(
            $currentIsList ? $current : $this->_toHighlightFieldList($current),
            $addedIsList ? $added : $this->_toHighlightFieldList($added)
        );
    }

    private function _toHighlightFieldList(array $fields): array
    {
        $list = [];
        foreach ($fields as $name => $options) {
            $list[] = [$name => $options];
        }

        return $list;
    }

    private function _isHighlightFieldList(array $fields): bool
    {
        if ([] === $fields || !\array_is_list($fields)) {
            return false;
        }

        foreach ($fields as $field) {
            // Field names only, or an entry of the list form: one field name with its options.
            if (!\is_array($field) && !\is_object($field)) {
                continue;
            }

            $entry = (array) $field;
            $options = \reset($entry);

            if (1 === \count($entry)
                && (\is_object($options) || (\is_array($options) && ([] === $options || !\array_is_list($options))))
            ) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * @return array|\stdClass
     */
    private function _toJsonObject(array $map)
    {
        return [] !== $map && \array_is_list($map) ? (object) $map : $map;
    }
}
