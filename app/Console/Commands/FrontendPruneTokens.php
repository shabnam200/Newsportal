<?php

namespace App\Console\Commands;

use App\Models\Portal;
use App\Services\TenantManager;
use App\Services\TenantProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class FrontendPruneTokens extends Command
{
    protected $signature = 'frontend:prune-tokens';
    protected $description = 'Delete expired reader API tokens from every tenant database';

    public function handle(TenantProvisioner $provisioner): int
    {
        $failed = 0;
        $totalDeleted = 0;

        Portal::whereNotNull('database_name')->each(function (Portal $portal) use ($provisioner, &$failed, &$totalDeleted): void {
            try {
                if (!$provisioner->databaseExists($portal->database_name)) {
                    $this->warn("SKIP  {$portal->database_name} (database does not exist)");
                    return;
                }

                TenantManager::connect($portal);
                $tenant = DB::connection('tenant');
                $deleted = 0;

                // The current schema calls this table reader_tokens. Also clean the
                // pre-rename name in installations where both tables were retained.
                foreach (['reader_tokens', 'frontend_user_tokens'] as $table) {
                    if ($tenant->getSchemaBuilder()->hasTable($table)) {
                        $deleted += $tenant->table($table)->where('expires_at', '<', now())->delete();
                    }
                }

                $totalDeleted += $deleted;
                $this->info("OK    {$portal->database_name} ({$deleted} expired tokens removed)");
            } catch (Throwable $exception) {
                $failed++;
                $this->error("FAIL  {$portal->database_name}: {$exception->getMessage()}");
            }
        });

        $this->info("Deleted {$totalDeleted} expired frontend token(s).");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
