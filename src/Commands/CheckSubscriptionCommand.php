<?php

namespace Mainlayer\Laravel\Commands;

use Illuminate\Console\Command;
use Mainlayer\Laravel\MainlayerClient;
use Mainlayer\Laravel\Models\MainlayerSubscription;

class CheckSubscriptionCommand extends Command
{
    protected $signature = 'mainlayer:check-subscription
                            {id : The subscription ID or wallet to check}
                            {--resource= : Filter by resource ID}';

    protected $description = 'Check the status of a Mainlayer subscription.';

    public function __construct(
        protected MainlayerClient $client
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $id = $this->argument('id');
        $resource = $this->option('resource');

        $subscription = MainlayerSubscription::query();

        if (is_numeric($id)) {
            $subscription->where('id', $id);
        } else {
            $subscription->where('wallet', $id);
        }

        if ($resource) {
            $subscription->where('resource_id', $resource);
        }

        $subscription = $subscription->first();

        if (! $subscription) {
            $this->error("Subscription not found for ID/wallet: {$id}");
            return self::FAILURE;
        }

        $this->info('');
        $this->info('  Mainlayer Subscription Status');
        $this->info('  =============================');
        $this->info('');

        $this->line("  ID:              <comment>{$subscription->id}</comment>");
        $this->line("  Wallet:          <comment>{$subscription->wallet}</comment>");
        $this->line("  Resource:        <comment>{$subscription->resource_id}</comment>");
        $this->line("  Status:          <fg={$this->statusColor($subscription->status)}>{$subscription->status}</>");
        $this->line("  Entitlement ID:  <comment>{$subscription->entitlement_id ?? 'N/A'}</comment>");
        $this->line("  Expires At:      <comment>{$subscription->expires_at?->toDateTimeString() ?? 'Never'}</comment>");
        $this->line("  Last Synced:     <comment>{$subscription->synced_at?->diffForHumans() ?? 'Never'}</comment>");
        $this->line("  Created:         <comment>{$subscription->created_at->diffForHumans()}</comment>");

        // Show derived state
        $this->line('');
        $this->line('  Derived State:');
        $this->line("  Is Active:       <fg={$this->statusColor($subscription->isActive() ? 'active' : 'inactive')}>{$this->yesNo($subscription->isActive())}</>");
        $this->line("  Has Expired:     <fg={$this->statusColor($subscription->hasExpired() ? 'inactive' : 'active')}>{$this->yesNo($subscription->hasExpired())}</>");

        if ($subscription->expires_at) {
            $days = $subscription->daysUntilExpiration();
            $this->line("  Days Until Exp:  <comment>{$days}</comment>");
        }

        $this->line("  Is Stale:        {$this->yesNo($subscription->isStale())}");
        $this->line('');

        return self::SUCCESS;
    }

    protected function statusColor(string $status): string
    {
        return match ($status) {
            'active' => 'green',
            'inactive' => 'red',
            default => 'yellow',
        };
    }

    protected function yesNo(bool $value): string
    {
        return $value ? '<fg=green>Yes</>' : '<fg=red>No</>';
    }
}
