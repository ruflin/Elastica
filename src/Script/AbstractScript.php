<?php

declare(strict_types=1);

namespace Elastica\Script;

use Elastica\AbstractUpdateAction;
use Elastica\Exception\InvalidException;
use Elastica\Util;

/**
 * Base class for Script object.
 *
 * Wherever scripting is supported in the Elasticsearch API, scripts can be referenced as "inline", "id" or "file".
 *
 * @author Nicolas Assing <nicolas.assing@gmail.com>
 * @author Tobias Schultze <http://tobion.de>
 * @author Martin Janser <martin.janser@liip.ch>
 *
 * @see https://www.elastic.co/guide/en/elasticsearch/reference/current/modules-scripting.html
 */
abstract class AbstractScript extends AbstractUpdateAction
{
    public const LANG_MOUSTACHE = 'moustache';
    public const LANG_EXPRESSION = 'expression';
    public const LANG_PAINLESS = 'painless';

    /**
     * Action settings which are also read from the script params if their setter was not called, and their setters.
     *
     * Not listed are `version`, `version_type` and `parent`, which Elasticsearch rejects for every update, and
     * `op_type`, as scripts only support updates.
     */
    private const DEPRECATED_PARAM_OPTIONS = [
        '_id' => 'setId',
        '_index' => 'setIndex',
        'routing' => 'setRouting',
        'retry_on_conflict' => 'setRetryOnConflict',
        'if_seq_no' => 'setSequenceNumber',
        'if_primary_term' => 'setPrimaryTerm',
        'refresh' => 'setRefresh',
        'timeout' => 'setTimeout',
        'fields' => 'setFields',
        'consistency' => 'setConsistency',
        'replication' => 'setReplication',
    ];

    /**
     * Settings of the update action set with their setters, like `setId()` and `setRouting()`.
     *
     * @var array<string, mixed>
     */
    private array $_actionOptions = [];

    /**
     * @var string|null
     */
    private $_lang;

    /**
     * @var bool|null
     */
    private $scriptedUpsert;

    /**
     * @param string|null $lang       Script language, see constants
     * @param string|null $documentId Document ID the script action should be performed on (only relevant in update context)
     */
    public function __construct(?array $params = null, ?string $lang = null, ?string $documentId = null)
    {
        if ($params) {
            $this->setParams($params);
        }

        if (null !== $lang) {
            $this->setLang($lang);
        }

        if (null !== $documentId) {
            $this->setId($documentId);
        }
    }

    /**
     * Factory to create a script object from data structure (reverse toArray).
     *
     * @param AbstractScript|array|string $data
     *
     * @throws InvalidException
     *
     * @return Script|ScriptId|self
     */
    public static function create($data)
    {
        if ($data instanceof self) {
            return $data;
        }

        if (\is_array($data)) {
            return self::_createFromArray($data);
        }

        if (\is_string($data)) {
            $class = self::class === static::class ? Script::class : static::class;

            return new $class($data);
        }

        throw new InvalidException('Failed to create script. Invalid data passed.');
    }

    public function setLang(string $lang): self
    {
        $this->_lang = $lang;

        return $this;
    }

    public function getLang(): ?string
    {
        return $this->_lang;
    }

    /**
     * Returns the script params.
     *
     * For backward compatibility they also contain the action settings, like `_id` and `routing`, unless a script param
     * has the same name. This will be removed in Elastica 10: use `ctx._id` and `ctx._routing` in update scripts.
     *
     * @return array<string, mixed>
     */
    public function getParams()
    {
        return $this->_params + $this->_actionOptions;
    }

    public function getParam($key)
    {
        if (!$this->hasParam($key)) {
            throw new InvalidException('Param '.$key.' does not exist');
        }

        return $this->getParams()[$key];
    }

    public function hasParam($key)
    {
        return isset($this->getParams()[$key]);
    }

    #[\ReturnTypeWillChange]
    public function count()
    {
        return \count($this->getParams());
    }

    /**
     * Returns the given action settings which were set with their setters, without falling back to the script params.
     *
     * @internal
     *
     * @param string[] $keys
     *
     * @return array<string, mixed>
     */
    public function getExplicitOptions(array $keys): array
    {
        return self::_filterOptions(\array_intersect_key($this->_actionOptions, \array_flip($keys)));
    }

    public function toArray(): array
    {
        $array = $this->getScriptTypeArray();

        if ($params = $this->getParams()) {
            $array['params'] = Util::listToObject($this->_convertArrayable($params));
        }

        if (null !== $this->_lang) {
            $array['lang'] = $this->_lang;
        }

        return ['script' => $array];
    }

    protected function _setActionOption(string $key, mixed $value): self
    {
        $this->_actionOptions[$key] = $value;

        return $this;
    }

    protected function _getActionOption(string $key): mixed
    {
        if (!$this->_hasActionOption($key)) {
            throw new InvalidException('Param '.$key.' does not exist');
        }

        if (\array_key_exists($key, $this->_actionOptions)) {
            return $this->_actionOptions[$key];
        }

        \trigger_error(\sprintf(
            'Using the script param "%1$s" as setting of the update is deprecated and will be removed in Elastica 10. Call %2$s() instead%3$s.',
            $key,
            self::DEPRECATED_PARAM_OPTIONS[$key],
            'routing' === $key ? ', or setRouting(null) if the param is only meant for the script' : ''
        ), \E_USER_DEPRECATED);

        return $this->_params[$key];
    }

    protected function _hasActionOption(string $key): bool
    {
        // A setter called with null wins over a script param of the same name
        if (\array_key_exists($key, $this->_actionOptions)) {
            return null !== $this->_actionOptions[$key];
        }

        return isset(self::DEPRECATED_PARAM_OPTIONS[$key], $this->_params[$key]);
    }

    protected function _removeActionOption(string $key): void
    {
        unset($this->_actionOptions[$key]);

        if (isset(self::DEPRECATED_PARAM_OPTIONS[$key])) {
            unset($this->_params[$key]);
        }
    }

    protected function _getActionOptions(array $keys): array
    {
        $options = [];

        foreach (\array_keys(\array_intersect_key($this->getParams(), \array_flip($keys))) as $key) {
            if ($this->_hasActionOption($key)) {
                $options[$key] = $this->_getActionOption($key);
            }
        }

        return $options;
    }

    /**
     * Returns an array with the script type as key and the script content as value.
     */
    abstract protected function getScriptTypeArray(): array;

    private static function _createFromArray(array $data)
    {
        $params = $data['script']['params'] ?? [];
        $lang = $data['script']['lang'] ?? null;

        // toArray() returns an object if the only param is named "0"
        if ($params instanceof \stdClass) {
            $params = (array) $params;
        }

        if (!\is_array($params)) {
            throw new InvalidException('Script params must be an array');
        }

        if (isset($data['script']['source'])) {
            return new Script(
                $data['script']['source'],
                $params,
                $lang
            );
        }

        if (isset($data['script']['id'])) {
            return new ScriptId(
                $data['script']['id'],
                $params,
                $lang
            );
        }

        throw new InvalidException('Failed to create script. Invalid data passed.');
    }

    public function setScriptedUpsert(bool $scriptedUpsert): void
    {
        $this->scriptedUpsert = $scriptedUpsert;
    }

    public function getScriptedUpsert(): ?bool
    {
        return $this->scriptedUpsert;
    }
}
