<?php

declare(strict_types=1);

namespace Elastica\Test\Query;

use Elastica\Document;
use Elastica\Exception\InvalidException;
use Elastica\Query\Fuzzy;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class FuzzyTest extends BaseTest
{
    #[Group('unit')]
    public function testAddField(): void
    {
        $fuzzy = new Fuzzy();
        $fuzzy->setField('user', 'Nicolas');
        $fuzzy->setFieldOption('boost', 1.0);

        $sameFuzzy = new Fuzzy();
        $sameFuzzy->setField('user', 'Nicolas');
        $sameFuzzy->setFieldOption('boost', 1.0);

        $this->assertEquals($sameFuzzy->toArray(), $fuzzy->toArray());
    }

    #[Group('unit')]
    public function testToArray(): void
    {
        $fuzzy = new Fuzzy();

        $fuzzy->setField('user', 'Nicolas');
        $fuzzy->setFieldOption('boost', 1.0);

        $expectedArray = [
            'fuzzy' => [
                'user' => [
                    'value' => 'Nicolas',
                    'boost' => 1.0,
                ],
            ],
        ];
        $this->assertEquals($expectedArray, $fuzzy->toArray(), 'Deprecated method failed');

        $fuzzy = new Fuzzy('user', 'Nicolas');
        $expectedArray = [
            'fuzzy' => [
                'user' => [
                    'value' => 'Nicolas',
                ],
            ],
        ];
        $this->assertEquals($expectedArray, $fuzzy->toArray());

        $fuzzy = new Fuzzy();
        $fuzzy->setField('user', 'Nicolas')->setFieldOption('boost', 1.0);
        $expectedArray = [
            'fuzzy' => [
                'user' => [
                    'value' => 'Nicolas',
                    'boost' => 1.0,
                ],
            ],
        ];
        $this->assertEquals($expectedArray, $fuzzy->toArray());
    }

    #[Group('unit')]
    public function testNeedSetFieldBeforeOption(): void
    {
        $fuzzy = new Fuzzy();
        $this->expectException(InvalidException::class);
        $this->expectExceptionMessage('No field has been set');
        $fuzzy->setFieldOption('boost', 1.0);
    }

    #[Group('functional')]
    public function testQuery(): void
    {
        $client = $this->_getClient();
        $index = $client->getIndex('test');
        $index->create([], [
            'recreate' => true,
        ]);

        $index->addDocuments([
            new Document('1', ['name' => 'Basel-Stadt']),
            new Document('2', ['name' => 'New York']),
            new Document('3', ['name' => 'Baden']),
            new Document('4', ['name' => 'Baden Baden']),
        ]);

        $index->refresh();

        $field = 'name';

        $fuzzy = new Fuzzy();
        $fuzzy->setField($field, 'Baden');

        $resultSet = $index->search($fuzzy);

        $this->assertEquals(2, $resultSet->count());
    }

    #[Group('unit')]
    public function testResetSingleField(): void
    {
        $fuzzy = new Fuzzy();
        $fuzzy->setField('name', 'value');
        $fuzzy->setField('name', 'other');
        $expected = [
            'fuzzy' => [
                'name' => [
                    'value' => 'other',
                ],
            ],
        ];
        $this->assertEquals($expected, $fuzzy->toArray());
    }

    #[Group('unit')]
    public function testResetSingleFieldNamedZero(): void
    {
        $fuzzy = new Fuzzy('0', 'value');
        $fuzzy->setField('0', 'other');

        $this->assertSame(['value' => 'other'], $fuzzy->getParam('0'));
        $this->assertCount(1, $fuzzy->getParams());
    }

    #[Group('unit')]
    public function testOnlySetSingleField(): void
    {
        $fuzzy = new Fuzzy();
        $fuzzy->setField('name', 'value');
        $this->expectException(InvalidException::class);
        $this->expectExceptionMessage('Fuzzy query can only support a single field.');
        $fuzzy->setField('name1', 'value1');
    }
}
