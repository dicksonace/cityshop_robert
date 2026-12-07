<?php

namespace App\Console\Commands;

use App\Services\FrpghCatalogSyncService;
use Illuminate\Console\Command;

class SyncFrpghCatalogCommand extends Command
{
    protected $signature = 'frpgh:sync-catalog';

    protected $description = 'Push GSM catalog + place-order slides to FRPGH mirror';

    public function handle(FrpghCatalogSyncService $sync): int
    {
        $this->info('Pushing GSM catalog to FRPGH…');
        $result = $sync->push();

        if (! ($result['ok'] ?? false)) {
            $this->error($result['message'] ?? 'Sync failed');
            if (! empty($result['response'])) {
                $this->line(is_string($result['response']) ? $result['response'] : json_encode($result['response']));
            }

            return self::FAILURE;
        }

        $counts = $result['counts'] ?? [];
        $this->info($result['message'] ?? 'Synced');
        $this->table(
            ['groups', 'services', 'fields', 'slides'],
            [[
                $counts['groups'] ?? 0,
                $counts['services'] ?? 0,
                $counts['fields'] ?? 0,
                $counts['slides'] ?? 0,
            ]]
        );

        return self::SUCCESS;
    }
}
