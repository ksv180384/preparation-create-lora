<?php

namespace App\Modules\Realtime\Actions;

use Illuminate\Support\Facades\DB;
use PDO;
use Pdo\Pgsql;
use RuntimeException;

class ListenForEvents
{
    public function __construct(private PublishOutbox $publisher) {}

    public function execute(): void
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        if (! $pdo instanceof Pgsql) {
            throw new RuntimeException('Outbox notifications require PostgreSQL.');
        }

        // Register before the first drain so that a commit between drain and wait wakes the listener.
        $pdo->exec('LISTEN studio_outbox');
        while ($connection->getPdo() === $pdo) {
            if ($this->publisher->execute(50) < 50) {
                // A retry can become due without a new transaction.
                $pdo->getNotify(PDO::FETCH_ASSOC, 5000);
            }
        }

        throw new RuntimeException('Outbox listener lost its database connection.');
    }
}
