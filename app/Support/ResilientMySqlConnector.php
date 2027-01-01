<?php

namespace App\Support;

use Illuminate\Database\Connectors\ConnectorInterface;
use Illuminate\Support\Sleep;
use PDO;
use PDOException;

/** Limit retries to opening the connection, before application SQL can run. */
final class ResilientMySqlConnector implements ConnectorInterface
{
    /** @var array<string,PDOException> Exhausted connections in this HTTP request only. */
    private array $refusals = [];

    public function __construct(
        private readonly ConnectorInterface $driver,
        private readonly bool $webWorker,
    ) {}

    /** @param array<string,mixed> $config */
    public function connect(#[\SensitiveParameter] array $config): PDO
    {
        $target = serialize([$config['name'] ?? null, $config['host'] ?? null, $config['port'] ?? null, $config['unix_socket'] ?? null]);
        if (isset($this->refusals[$target])) {
            throw $this->refusals[$target];
        }

        if ($this->webWorker && ($config['persistent_web'] ?? false)) {
            $config['options'][PDO::ATTR_PERSISTENT] = true;
        }

        try {
            return $this->driver->connect($config);
        } catch (PDOException $error) {
            if (! DatabaseFailure::refusedDuringConnect($error)) {
                throw $error;
            }

            // Wait past the hosting plan's one-second connection window and spread concurrent retries.
            Sleep::usleep(random_int(1050000, 1300000));

            try {
                return $this->driver->connect($config);
            } catch (PDOException $retryError) {
                if ($this->webWorker && DatabaseFailure::refusedDuringConnect($retryError)) {
                    $this->refusals[$target] = $retryError;
                }

                throw $retryError;
            }
        }
    }
}
