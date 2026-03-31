<?php

namespace Mainlayer\Laravel\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Mainlayer\Laravel\MainlayerClient;
use Mainlayer\Laravel\Models\MainlayerSubscription;

class SyncMainlayerSubscriptionsCommand extends Command
{
    protected $signature = 'mainlayer:sync-subscriptions
                            {--resource= : Limit sync to a specific resource ID}
                            {--expired-only : Sync only expired subscriptions}
                            {--model=App\Models\User : The subscriber model class}
                            {--batch-size=100 : Number of subscriptions to sync per batch}';

    protected $description = 'Sync subscription state from Mainlayer for all or filtered subscriptions.';

    public function __construct(
        protected MainlayerClient $client
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('');
        $this->info('  Mainlayer Subscription Sync');
        $this->info('  ============================');
        $this->info('');

        $resource = $this->option('resource');
        $expiredOnly = $this->option('expired-only');
        $batchSize = (int) $this->option('batch-size');

        // Build query
        $query = MainlayerSubscription::query();

        if ($resource) {
            $query->forResource($resource);
            $this->line("  Filtering to resource: <comment>{$resource}</comment>");
        }

        if ($expiredOnly) {
            $query->expired();
            $this->line('  Filtering to expired subscriptions only');
        }

        $total = $query->count();

        if ($total === 0) {
            $this->info('  No subscriptions to sync.');
            return self::SUCCESS;
        }

        $this->line("  Syncing <comment>{$total}</comment> subscription(s)...");
        $this->line('');

        $bar = $this->output->createProgressBar($total);
        $bar->setFormat('%current%/%max% [%bar%] %percent:3s%% -- %message%');

        $synced = 0;
        $failed = 0;

        $query->chunk($batchSize, function ($subscriptions) use (&$synced, &$failed, $bar) {
            foreach ($subscriptions as $subscription) {
                try {
                    $result = $this->client->checkEntitlement(
                        $subscription->wallet,
                        $subscription->resource_id
                    );

                    $subscription->update([
                        'status' => ($result['valid'] ?? false) ? 'active' : 'inactive',
                        'entitlement_id' => $result['entitlement_id'] ?? null,
                        'expires_at' => isset($result['expires_at']) ? \Carbon\Carbon::parse($result['expires_at']) : null,
                        'synced_at' => now(),
                    ]);

                    $synced++;
                    $bar->setMessage("Synced {$synced}");
                } catch (\Throwable $e) {
                    $failed++;
                    $bar->setMessage("Failed {$failed}");

                    if ($this->isVerbose()) {
                        $this->warn("Failed to sync subscription {$subscription->id}: {$e->getMessage()}");
                    }
                }

                $bar->advance();
            }
        });

        $bar->finish();
        $this->line('');
        $this->line('');

        $this->info("  Sync Complete:");
        $this->line("  <fg=green>✓</> {$synced} subscription(s) synced successfully");
        if ($failed > 0) {
            $this->warn("  {$failed} subscription(s) failed to sync");
        }
        $this->line('');

        return self::SUCCESS;
    }
}
