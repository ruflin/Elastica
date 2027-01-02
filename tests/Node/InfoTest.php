<?php

declare(strict_types=1);

namespace Elastica\Test\Node;

use Elastica\Client;
use Elastica\Cluster;
use Elastica\Node;
use Elastica\Node\Info as NodeInfo;
use Elastica\Response;
use Elastica\Test\Base as BaseTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
class InfoTest extends BaseTest
{
    #[Group('functional')]
    public function testGet(): void
    {
        $client = $this->_getClient();
        $names = $client->getCluster()->getNodeNames();
        $name = \reset($names);

        $node = new Node($name, $client);
        $info = new NodeInfo($node);

        $this->assertNull($info->get('os', 'mem', 'total'));

        // Load os infos
        $info = new NodeInfo($node, ['os', 'process', 'jvm']);

        $this->assertNotNull($info->get('os', 'name'));
        $this->assertNotNull($info->get('process', 'id'));
        $this->assertNotNull($info->get('jvm', 'mem', 'heap_init_in_bytes'));
        $this->assertIsArray($info->get('jvm', 'mem'));
        $this->assertNull($info->get('test', 'notest', 'notexist'));
    }

    #[Group('functional')]
    public function testHasPlugin(): void
    {
        $client = $this->_getClient();
        $nodes = $client->getCluster()->getNodes();
        $node = $nodes[0];
        $info = $node->getInfo();

        $this->assertFalse($info->hasPlugin('foo'));

        if (\version_compare($_SERVER['ES_VERSION'], '8.4.0', '>=')) {
            $this->markTestSkipped('The Ingest Attachment plugin is now included in Elasticsearch. https://www.elastic.co/guide/en/elasticsearch/plugins/8.4/ingest-attachment.html');
        } else {
            $this->assertTrue($info->hasPlugin('ingest-attachment'));
        }
    }

    #[Group('unit')]
    #[DataProvider('publishAddressProvider')]
    public function testGetIpAndPort(string $publishAddress, string $ip, string $port): void
    {
        $node = new Node('node-id', $this->_getClient());
        $info = new class($node, $publishAddress) extends NodeInfo {
            public function __construct(Node $node, string $publishAddress)
            {
                $this->_node = $node;
                $this->_data = ['http' => ['publish_address' => $publishAddress]];
            }
        };

        $this->assertSame($ip, $info->getIp());
        $this->assertSame($port, $info->getPort());
    }

    public static function publishAddressProvider(): iterable
    {
        yield 'IPv4' => ['192.168.1.115:9201', '192.168.1.115', '9201'];
        yield 'host name and IPv4' => ['es01.example.com/192.168.1.115:9201', '192.168.1.115', '9201'];
        yield 'IPv6' => ['[::1]:9201', '::1', '9201'];
        yield 'host name and IPv6' => ['es01.example.com/[2001:db8::1]:9201', '2001:db8::1', '9201'];
        yield 'address without port' => ['es01.example.com', '', ''];
    }

    #[Group('unit')]
    public function testGetIpAndPortWhenHttpDisabledKeepsLoadedMetrics(): void
    {
        $node = new Node('node-id', $this->_getClient());
        $info = new class($node) extends NodeInfo {
            public int $refreshCalls = 0;

            public function __construct(Node $node)
            {
                $this->_node = $node;
                $this->_params = [];
                $this->_data = ['jvm' => ['version' => '21']];
            }

            public function refresh(array $params = []): Response
            {
                ++$this->refreshCalls;
                $this->_params = $params;
                $this->_data = [];

                return new Response([]);
            }
        };

        $this->assertSame('', $info->getIp());
        $this->assertSame('', $info->getPort());
        $this->assertSame(0, $info->refreshCalls);
        $this->assertSame(['version' => '21'], $info->get('jvm'));
    }

    #[Group('unit')]
    public function testGetIpAndPortRefreshesSubsetAtMostOnceWhenHttpMissing(): void
    {
        $node = new Node('node-id', $this->_getClient());
        $info = new class($node) extends NodeInfo {
            public int $refreshCalls = 0;

            public function __construct(Node $node)
            {
                $this->_node = $node;
                $this->_params = ['jvm'];
                $this->_data = ['jvm' => ['version' => '21']];
            }

            public function refresh(array $params = []): Response
            {
                ++$this->refreshCalls;
                $this->_params = $params;

                return new Response([]);
            }
        };

        $this->assertSame('', $info->getIp());
        $this->assertSame('', $info->getPort());
        $this->assertSame(1, $info->refreshCalls);
    }

    #[Group('unit')]
    public function testClusterGetNodesCastsNumericNodeIdToString(): void
    {
        $cluster = new class($this->_getClient()) extends Cluster {
            public function __construct(Client $client)
            {
                $this->_client = $client;
                $this->_data = ['nodes' => ['0' => ['name' => 'node-0']]];
            }
        };

        $nodes = $cluster->getNodes();
        $this->assertCount(1, $nodes);
        $this->assertSame('0', $nodes[0]->getId());
    }

    #[Group('functional')]
    public function testGetIpAndPortOfCluster(): void
    {
        $info = $this->_getClient()->getCluster()->getNodes()[0]->getInfo();

        $this->assertNotFalse(\filter_var($info->getIp(), \FILTER_VALIDATE_IP));
        $this->assertSame('9200', $info->getPort());
    }

    #[Group('functional')]
    public function testGetIpAndPortWhenHttpInfoWasNotLoaded(): void
    {
        $node = $this->_getClient()->getCluster()->getNodes()[0];
        $info = new NodeInfo($node, ['jvm']);

        $this->assertNotFalse(\filter_var($info->getIp(), \FILTER_VALIDATE_IP));
        $this->assertSame('9200', $info->getPort());
        // The previously requested information is still there
        $this->assertNotNull($info->get('jvm'));
    }

    #[Group('functional')]
    public function testGetId(): void
    {
        $client = $this->_getClient();
        $nodes = $client->getCluster()->getNodes();

        $ids = [];

        foreach ($nodes as $node) {
            $id = $node->getInfo()->getId();

            // Checks that the ids are unique
            $this->assertNotContains($id, $ids);
            $ids[] = $id;
        }
    }

    #[Group('functional')]
    public function testGetName(): void
    {
        $client = $this->_getClient();

        $data = $client->nodes()->stats()->asArray();
        $rawNodes = $data['nodes'];

        $nodes = $client->getCluster()->getNodes();

        foreach ($nodes as $node) {
            $this->assertEquals($rawNodes[$node->getId()]['name'], $node->getInfo()->getName());
        }
    }

    #[Group('functional')]
    public function testParams(): void
    {
        $client = $this->_getClient();

        $info = $client->getCluster()->getNodes()[0]->getInfo();

        $this->assertArrayHasKey('plugins', $info->getData());
        $info->refresh(['jvm']);
        $this->assertArrayNotHasKey('plugins', $info->getData());
    }
}
