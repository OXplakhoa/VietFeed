<?php

namespace App\StoryProcessing;

use Laudis\Neo4j\Authentication\Authenticate;
use Laudis\Neo4j\ClientBuilder;
use Laudis\Neo4j\Contracts\ClientInterface;
use Laudis\Neo4j\Contracts\TransactionInterface;
use Laudis\Neo4j\Databags\DriverConfiguration;
use Laudis\Neo4j\Databags\TransactionConfiguration;
use Laudis\Neo4j\Types\CypherList;

/** Central client construction; do not expose driver errors containing credentials to CLI. */
class Neo4jClient
{
    private ?ClientInterface $client = null;

    public function run(string $query, array $parameters = []): CypherList
    {
        try {
            return $this->driver()->run($query, $parameters);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Neo4j request failed ('.$e::class.')', 0, $e);
        }
    }

    /** Execute a strictly read-only Cypher statement with a bounded transaction timeout. */
    public function runRead(string $query, array $parameters = [], ?float $timeoutSeconds = null): CypherList
    {
        try {
            $timeout = $timeoutSeconds ?? (float) config('nosql.neo4j.read_timeout', 3.0);
            $config = TransactionConfiguration::default()->withTimeout(max(0.5, $timeout));

            return $this->driver()->readTransaction(
                static fn (TransactionInterface $tsx): CypherList => $tsx->run($query, $parameters),
                config: $config,
            );
        } catch (\Throwable $e) {
            throw new \RuntimeException('Neo4j request failed ('.$e::class.')', 0, $e);
        }
    }

    private function driver(): ClientInterface
    {
        if (! $this->client) {
            $cfg = config('nosql.neo4j');
            $driverConfig = DriverConfiguration::default()
                ->withAcquireConnectionTimeout(max(0.5, (float) ($cfg['connect_timeout'] ?? 2.0)))
                ->withSocketTimeoutSeconds(max(1.0, (float) ($cfg['socket_timeout'] ?? 5.0)));

            $this->client = ClientBuilder::create()
                ->withDefaultDriverConfiguration($driverConfig)
                ->withDriver(
                    'bolt',
                    sprintf('bolt://%s:%d', $cfg['host'], (int) $cfg['bolt_port']),
                    Authenticate::basic($cfg['username'] ?? 'neo4j', $cfg['password'] ?? ''),
                )
                ->build();
        }

        return $this->client;
    }
}
