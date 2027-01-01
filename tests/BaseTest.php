<?php

declare(strict_types=1);

namespace Elastica\Test;

use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class BaseTest extends Base
{
    #[Group('unit')]
    public function testBuildUniqueIdProducesUniqueValidNames(): void
    {
        $ids = [];
        for ($i = 0; $i < 50; ++$i) {
            $id = static::buildUniqueId();
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9]+$/', $id);
            $ids[] = $id;
        }

        $this->assertCount(50, \array_unique($ids));
    }
}
