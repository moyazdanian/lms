<?php

namespace App\Console\Commands;

use App\Support\DemoMode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Restore the public demo to its seeded state.
 *
 * Scheduled nightly from routes/console.php. It is deliberately destructive
 * and refuses to run unless DEMO_MODE=true (or --force is passed), so copying
 * the demo folder onto a real installation cannot wipe it by accident.
 */
class DemoReset extends Command
{
    protected $signature = 'demo:reset
        {--force : run even when DEMO_MODE is not enabled}
        {--keep-down : leave the application in maintenance mode (debugging)}';

    protected $description = 'Rebuild the demo database and media from the seed data';

    public function handle(): int
    {
        if (! DemoMode::enabled() && ! $this->option('force')) {
            $this->error('DEMO_MODE is not enabled. Refusing to wipe the database.');
            $this->line('Set DEMO_MODE=true in .env, or pass --force if you are certain.');

            return self::FAILURE;
        }

        $this->info('Resetting the demo at '.now()->toDateTimeString().'…');

        $down = false;

        try {
            // A short maintenance window avoids visitors seeing half-dropped
            // tables while `migrate:fresh` runs. It is released in `finally`
            // even when the seed fails.
            if (! $this->option('keep-down')) {
                Artisan::call('down', ['--retry' => 30]);
                $down = true;
            }

            $this->clearUploads();

            $this->line('Rebuilding the database…');
            Artisan::call('migrate:fresh', [
                '--seed' => true,
                '--force' => true,
            ]);
            $this->output->write(Artisan::output());

            $this->line('Clearing caches…');
            Artisan::call('optimize:clear');
            $this->output->write(Artisan::output());

            // Public disk symlink is normally created on boot; recreate it if
            // the volume was recreated.
            if (! File::exists(public_path('storage'))) {
                Artisan::call('storage:link');
            }

            $this->newLine();
            $this->info('Demo reset complete. All visitor-created data and uploads were removed.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->newLine();
            $this->error('Demo reset failed: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($down && ! $this->option('keep-down')) {
                Artisan::call('up');
            }
        }
    }

    /**
     * Remove everything visitors could have uploaded, keeping the dotfiles
     * that make the storage directories exist in a fresh checkout.
     */
    private function clearUploads(): void
    {
        foreach ([storage_path('app/public'), storage_path('app/private')] as $directory) {
            if (! File::isDirectory($directory)) {
                continue;
            }

            foreach (File::directories($directory) as $subDirectory) {
                File::deleteDirectory($subDirectory);
            }

            foreach (File::files($directory) as $file) {
                if ($file->getFilename() !== '.gitignore') {
                    File::delete($file->getPathname());
                }
            }
        }

        foreach (['cache', 'sessions', 'views'] as $folder) {
            $path = storage_path('framework/'.$folder);
            File::ensureDirectoryExists($path);
            File::cleanDirectory($path);
        }

        // The file cache store keeps its data one level deeper; deleting the
        // parent contents removes it, so put it back before the next request.
        File::ensureDirectoryExists(storage_path('framework/cache/data'));
    }
}
