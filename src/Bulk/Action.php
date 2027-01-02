<?php

declare(strict_types=1);

namespace Elastica\Bulk;

use Elastica\Bulk;
use Elastica\Index;
use Elastica\JSON;
use Elastica\Util;

class Action
{
    public const OP_TYPE_CREATE = 'create';
    public const OP_TYPE_INDEX = 'index';
    public const OP_TYPE_DELETE = 'delete';
    public const OP_TYPE_UPDATE = 'update';

    /**
     * @var array
     */
    public static $opTypes = [
        self::OP_TYPE_CREATE,
        self::OP_TYPE_INDEX,
        self::OP_TYPE_DELETE,
        self::OP_TYPE_UPDATE,
    ];

    /**
     * @var string
     */
    protected $_opType;

    /**
     * @var array
     */
    protected $_metadata = [];

    /**
     * @var array|string
     */
    protected $_source = [];

    public function __construct(string $opType = self::OP_TYPE_INDEX, array $metadata = [], array $source = [])
    {
        $this->setOpType($opType);
        $this->setMetadata($metadata);
        $this->setSource($source);
    }

    public function __toString(): string
    {
        $string = JSON::stringify($this->getActionMetadata(), \JSON_FORCE_OBJECT).Bulk::DELIMITER;

        if ($this->hasSource()) {
            $source = $this->getSource();
            if ([] === $source) {
                // An empty array would be encoded as a JSON list.
                $string .= '{}';
            } elseif (\is_string($source)) {
                $string .= $source;
            } elseif ($this->_hasJsonStringDocument($source)) {
                $parts = [];
                foreach ($this->_keepJsonObjects($source) as $key => $value) {
                    $isJson = ('doc' === $key || 'upsert' === $key) && \is_string($value);
                    $parts[] = JSON::stringify((string) $key).': '.($isJson ? $value : JSON::stringify($value, \JSON_UNESCAPED_UNICODE));
                }
                $string .= '{'.\implode(', ', $parts).'}';
            } else {
                $string .= JSON::stringify($this->_keepJsonObjects($source), \JSON_UNESCAPED_UNICODE);
            }
            $string .= Bulk::DELIMITER;
        }

        return $string;
    }

    /**
     * @return $this
     */
    public function setOpType(string $type): self
    {
        $this->_opType = $type;

        return $this;
    }

    public function getOpType(): string
    {
        return $this->_opType;
    }

    /**
     * @return $this
     */
    public function setMetadata(array $metadata): self
    {
        $this->_metadata = $metadata;

        return $this;
    }

    public function getMetadata(): array
    {
        return $this->_metadata;
    }

    public function getActionMetadata(): array
    {
        return [$this->_opType => $this->getMetadata()];
    }

    /**
     * @param array|string $source
     *
     * @return $this
     */
    public function setSource($source): self
    {
        $this->_source = $source;

        return $this;
    }

    /**
     * @return array|string
     */
    public function getSource()
    {
        return $this->_source;
    }

    public function hasSource(): bool
    {
        return !empty($this->_source);
    }

    /**
     * @param Index|string $index
     *
     * @return $this
     */
    public function setIndex($index): self
    {
        if ($index instanceof Index) {
            $index = $index->getName();
        }
        $this->_metadata['_index'] = $index;

        return $this;
    }

    /**
     * @return $this
     */
    public function setId(string $id): self
    {
        $this->_metadata['_id'] = $id;

        return $this;
    }

    /**
     * @param int|string $routing
     *
     * @return $this
     */
    public function setRouting($routing): self
    {
        $this->_metadata['routing'] = $routing;

        return $this;
    }

    public function toArray(): array
    {
        $data[] = $this->getActionMetadata();
        if ($this->hasSource()) {
            $data[] = $this->getSource();
        }

        return $data;
    }

    public static function isValidOpType(?string $opType = null): bool
    {
        return \in_array($opType, self::$opTypes, true);
    }

    /**
     * Whether an update has an already JSON encoded `doc` or `upsert`, which has to be inserted as it is.
     */
    private function _hasJsonStringDocument(array $source): bool
    {
        return self::OP_TYPE_UPDATE === $this->_opType
            && (\is_string($source['doc'] ?? null) || \is_string($source['upsert'] ?? null));
    }

    /**
     * The source line and the `doc` and `upsert` of an update have to be JSON objects.
     *
     * @return array|\stdClass
     */
    private function _keepJsonObjects(array $source)
    {
        if (self::OP_TYPE_UPDATE !== $this->_opType) {
            return Util::listToObject($source);
        }

        foreach (['doc', 'upsert'] as $key) {
            if (isset($source[$key])) {
                $source[$key] = [] === $source[$key] ? new \stdClass() : Util::listToObject($source[$key]);
            }
        }

        return $source;
    }
}
