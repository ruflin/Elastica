<?php

declare(strict_types=1);

namespace Elastica\Test;

use Elastica\Cluster;
use Elastica\Node;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('functional')]
class ClusterTest extends BaseTest
{
    public function testGetNodeNames(): void
    {
        $client = $this->_getClient();
        $cluster = new Cluster($client);

        $data = $client->nodes()->info()->asArray();
        $rawNodes = $data['nodes'];

        $expectedNodeNames = [];
        foreach ($rawNodes as $rawNode) {
            $expectedNodeNames[] = $rawNode['name'];
        }

        $nodes = $cluster->getNodeNames();
        \sort($expectedNodeNames);
        \sort($nodes);

        $this->assertSame($expectedNodeNames, $nodes);
    }

    public function testGetNodes(): void
    {
        $cluster = $this->_getClient()->getCluster();
        $nodes = $cluster->getNodes();

        $this->assertGreaterThan(0, \count($nodes));
        $this->assertContainsOnlyInstancesOf(Node::class, $nodes);
    }

    public function testGetState(): void
    {
        $cluster = $this->_getClient()->getCluster();
        $state = $cluster->getState();

        $this->assertArrayHasKey('cluster_name', $state);
        $this->assertArrayHasKey('cluster_uuid', $state);
        $this->assertArrayHasKey('state_uuid', $state);
    }

    public function testGetIndexNames(): void
    {
        $cluster = $this->_getClient()->getCluster();

        $index = $this->_createIndex();
        $indexName = $index->getName();

        $index->delete();
        $cluster->refresh();

        // Checks that index does not exist
        $indexNames = $cluster->getIndexNames();
        $this->assertNotContains($indexName, $indexNames);

        $index = $this->_createIndex();
        $cluster->refresh();

        // Now index should exist
        $indexNames = $cluster->getIndexNames();
        $this->assertContains($index->getname(), $indexNames);
    }

    public function testGetIndexNamesReturnsNumericNamesAsStrings(): void
    {
        $client = $this->_getClient();
        $client->getIndex('0')->create([], ['recreate' => true]);

        $indexNames = $client->getCluster()->getIndexNames();

        $this->assertContains('0', $indexNames);
        $this->assertContainsOnly('string', $indexNames);
    }

    public function testGetHealth(): void
    {
        $client = $this->_getClient();

        // Replicas of indices created by earlier tests (or lazily by ES, like .tasks) may still be
        // initializing on the 2-node test cluster, which reports yellow until they are allocated
        $client->cluster()->health(['wait_for_status' => 'green', 'timeout' => '30s']);

        $health = $client->getCluster()->getHealth();
        $this->assertSame('green', $health->getStatus());
    }

    public function testGetSettings(): void
    {
        $settings = $this->_getClient()->getCluster()->getSettings();
        $this->assertArrayHasKey('persistent', $settings->get());
        $this->assertArrayHasKey('transient', $settings->get());
    }
}
