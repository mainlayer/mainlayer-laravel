<?php

namespace Mainlayer\Laravel\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Mainlayer\Laravel\MainlayerClient;

class MainlayerSetupCommand extends Command
{
    protected $signature = 'mainlayer:setup
                            {--api-key= : Your Mainlayer API key (will be written to .env)}
                            {--publish : Publish config and migrations without prompting}
                            {--migrate : Run migrations after setup}';

    protected $description = 'Set up the Mainlayer payment package: publish config, migrations, and verify API connectivity.';

    public function __construct(
        protected MainlayerClient $client
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('');
        $this->info('  Mainlayer Laravel Package Setup');
        $this->info('  ================================');
        $this->info('');

        // Step 1: Publish config
        if ($this->option('publish') || $this->confirm('Publish Mainlayer config file?', true)) {
            $this->callSilent('vendor:publish', [
                '--tag' => 'mainlayer-config',
                '--force' => false,
            ]);
            $this->line('  <fg=green>✓</> Config published to <comment>config/mainlayer.php</comment>');
        }

        // Step 2: Publish migrations
        if ($this->option('publish') || $this->confirm('Publish Mainlayer database migrations?', true)) {
            $this->callSilent('vendor:publish', [
                '--tag' => 'mainlayer-migrations',
                '--force' => false,
            ]);
            $this->line('  <fg=green>✓</> Migrations published to <comment>database/migrations/</comment>');
        }

        // Step 3: API key
        $apiKey = $this->option('api-key') ?: $this->secret(
            '  Enter your Mainlayer API key (leave blank to skip)'
        );

        if (! empty($apiKey)) {
            $this->writeEnvKey('MAINLAYER_API_KEY', $apiKey);
            $this->line('  <fg=green>✓</> MAINLAYER_API_KEY written to <comment>.env</comment>');
        } else {
            $this->warn('  Skipped API key — add MAINLAYER_API_KEY to your .env file manually.');
        }

        // Step 4: Run migrations
        if ($this->option('migrate') || $this->confirm('Run migrations now?', true)) {
            $this->call('migrate', ['--force' => app()->isProduction()]);
            $this->line('  <fg=green>✓</> Migrations complete');
        }

        // Step 5: Verify connectivity
        if (! empty($apiKey) && $this->confirm('Verify API connectivity now?', true)) {
            $this->verifyConnectivity($apiKey);
        }

        $this->info('');
        $this->info('  Setup complete! Add the middleware to protect your routes:');
        $this->line('');
        $this->line("  <fg=cyan>Route::middleware('mainlayer')->group(function () {</>");
        $this->line("  <fg=cyan>    Route::get('/api/resource', [ResourceController::class, 'index']);</>");
        $this->line("  <fg=cyan>});</>");
        $this->info('');

        return self::SUCCESS;
    }

    /**
     * Write or update a key in the .env file.
     */
    protected function writeEnvKey(string $key, string $value): void
    {
        $envPath = base_path('.env');

        if (! File::exists($envPath)) {
            File::put($envPath, "{$key}={$value}\n");
            return;
        }

        $content = File::get($envPath);

        if (preg_match("/^{$key}=.*/m", $content)) {
            $content = preg_replace("/^{$key}=.*/m", "{$key}={$value}", $content);
        } else {
            $content .= "\n{$key}={$value}\n";
        }

        File::put($envPath, $content);
    }

    /**
     * Test connectivity to the Mainlayer API.
     */
    protected function verifyConnectivity(string $apiKey): void
    {
        $this->line('  Verifying Mainlayer API connectivity...');

        try {
            // Swap the API key in the client for the freshly entered key.
            $client = new MainlayerClient([
                'api_key' => $apiKey,
                'base_url' => config('mainlayer.base_url', 'https://api.mainlayer.xyz'),
                'timeout' => 10,
                'retries' => 0,
                'logging' => ['enabled' => false],
            ]);

            $client->getUsage();

            $this->line('  <fg=green>✓</> Connected to Mainlayer API successfully!');
        } catch (\Throwable $e) {
            $this->warn('  Could not connect to the Mainlayer API: ' . $e->getMessage());
            $this->warn('  Please check your API key and network connectivity.');
        }
    }
}
