<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Bulk;
use Elastica\Index;
use Elastica\Script\Script;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class ScriptedUpsertTest extends BaseTest
{
    #[Group('unit')]
    #[DataProvider('bulkSourceProvider')]
    public function testBulkSource(?array $upsert, bool $scriptedUpsert, string $expectedSource): void
    {
        $bulk = new Bulk($this->_getClient());
        // Without an ID, which ends up in the script params
        $bulk->addScript($this->createScript($upsert, $scriptedUpsert));

        $this->assertSame($expectedSource, \explode("\n", (string) $bulk)[1]);
    }

    /**
     * @return iterable<string, array{array<string, int>|null, bool, string}>
     */
    public static function bulkSourceProvider(): iterable
    {
        $script = '"script":{"source":"ctx._source.n = 1"}';

        yield 'no upsert' => [null, true, '{'.$script.',"scripted_upsert":true,"upsert":{}}'];
        yield 'empty upsert' => [[], true, '{'.$script.',"scripted_upsert":true,"upsert":{}}'];
        yield 'upsert' => [['n' => 0], true, '{'.$script.',"scripted_upsert":true,"upsert":{"n":0}}'];
        yield 'not scripted' => [['n' => 0], false, '{'.$script.',"upsert":{"n":0}}'];
        yield 'not scripted without upsert' => [null, false, '{'.$script.'}'];
    }

    #[Group('functional')]
    #[DataProvider('updateProvider')]
    public function testScriptRunsOnMissingDocument(\Closure $update, ?array $upsert): void
    {
        $index = $this->_createIndex();

        $script = $this->createScript($upsert, true);
        $script->setId('1');

        $update($index, $script);

        $this->assertSame(['n' => 1], $index->getDocument('1')->getData());
    }

    /**
     * @return iterable<string, array{\Closure, array<string, int>|null}>
     */
    public static function updateProvider(): iterable
    {
        $updates = [
            'Client::updateDocument()' => static function (Index $index, Script $script): void {
                $index->getClient()->updateDocument('1', $script, $index->getName());
            },
            'Index::updateDocument()' => static function (Index $index, Script $script): void {
                $index->updateDocument($script);
            },
            'bulk' => static function (Index $index, Script $script): void {
                $bulk = new Bulk($index->getClient());
                $bulk->setIndex($index);
                $bulk->addScript($script);
                $bulk->send();
            },
        ];

        foreach ($updates as $name => $update) {
            yield $name.' without upsert' => [$update, null];
            yield $name.' with empty upsert' => [$update, []];
            yield $name.' with upsert' => [$update, ['n' => 0]];
        }
    }

    private function createScript(?array $upsert, bool $scriptedUpsert): Script
    {
        $script = new Script('ctx._source.n = 1');
        $script->setScriptedUpsert($scriptedUpsert);

        if (null !== $upsert) {
            $script->setUpsert($upsert);
        }

        return $script;
    }
}
