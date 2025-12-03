<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;
use Illuminate\Support\Facades\File;

class ProjectSetupCommand extends Command
{
    protected $signature = 'project:setup
                            {--no-npm : Lewati proses npm install & build}
                            {--no-migrate : Lewati migrate & seeding}
                            {--fresh : Jalankan migrate:fresh --seed (reset database)}
                            {--simple : Mode sederhana tanpa animasi}';

    protected $description = 'Setup otomatis seluruh proyek (install dependencies, copy .env, migrate, seed, build assets, dll)';

    private $spinnerChars = ['⠋', '⠙', '⠹', '⠸', '⠼', '⠴', '⠦', '⠧', '⠇', '⠏'];
    private $spinnerIndex = 0;
    private $startTime;
    private $currentSection = '';
    private $sectionStartTime = 0;

    public function handle()
    {
        $this->startTime = microtime(true);
        $this->showHeader();

        $results = [
            'env' => $this->setupEnv(),
            'composer' => $this->setupComposer(),
            'app_key' => $this->generateAppKey(),
            'storage' => $this->createStorageLink(),
            'database' => $this->setupDatabase(),
            'assets' => $this->setupAssets(),
            'optimization' => $this->optimizeApplication(),
        ];

        $this->showCompletion($results);
        return 0;
    }

    private function showHeader()
    {
        $this->line("\n<fg=blue>╔══════════════════════════════════════════════════════════════╗</>");
        $this->line("<fg=blue>║</> <fg=cyan;options=bold>🏗️  LARAVEL PROJECT SETUP AUTOMATION</>                      <fg=blue>║</>");
        $this->line("<fg=blue>║</> <fg=gray>Setup lengkap proyek Laravel dalam satu perintah</fg=gray>          <fg=blue>║</>");
        $this->line("<fg=blue>╚══════════════════════════════════════════════════════════════╝</>");

        $this->line("\n<fg=white;options=bold>📋 KONFIGURASI:</>");
        $this->line("  <fg=cyan>•</> NPM Install: " . ($this->option('no-npm') ? "<fg=red>DISABLED</>" : "<fg=green>ENABLED</>"));
        $this->line("  <fg=cyan>•</> Database Migrate: " . ($this->option('no-migrate') ? "<fg=red>DISABLED</>" : "<fg=green>ENABLED</>"));
        $this->line("  <fg=cyan>•</> Fresh Database: " . ($this->option('fresh') ? "<fg=yellow>YES</>" : "<fg=gray>NO</>"));
        $this->line("  <fg=cyan>•</> Mode Animasi: " . ($this->option('simple') ? "<fg=gray>SIMPLE</>" : "<fg=magenta>FANCY</>"));

        $this->line("\n<fg=white;options=bold>🚀 MEMULAI SETUP...</>\n");
    }

    private function setupEnv()
    {
        return $this->runSection('Konfigurasi Environment', function () {
            $envPath = base_path('.env');
            $examplePath = base_path('.env.example');

            if (!File::exists($envPath)) {
                if (File::exists($examplePath)) {
                    File::copy($examplePath, $envPath);
                    return ['status' => 'success', 'message' => 'File .env dibuat dari .env.example'];
                } else {
                    return ['status' => 'warning', 'message' => '.env.example tidak ditemukan'];
                }
            }
            return ['status' => 'skipped', 'message' => 'File .env sudah ada'];
        });
    }

    private function setupComposer()
    {
        return $this->runSection('Install Composer Dependencies', function () {
            $this->execProcess(['composer', 'install', '--no-interaction', '--prefer-dist']);
            return ['status' => 'success', 'message' => 'Dependencies berhasil diinstall'];
        });
    }

    private function generateAppKey()
    {
        return $this->runSection('Generate Application Key', function () {
            if (!env('APP_KEY')) {
                Artisan::call('key:generate', ['--force' => true]);
                return ['status' => 'success', 'message' => 'APP_KEY berhasil digenerate'];
            }
            return ['status' => 'skipped', 'message' => 'APP_KEY sudah ada'];
        });
    }

    private function createStorageLink()
    {
        return $this->runSection('Create Storage Link', function () {
            if (!file_exists(public_path('storage'))) {
                Artisan::call('storage:link');
                return ['status' => 'success', 'message' => 'Storage link berhasil dibuat'];
            }
            return ['status' => 'skipped', 'message' => 'Storage link sudah ada'];
        });
    }

    private function setupDatabase()
    {
        if ($this->option('no-migrate')) {
            return ['status' => 'skipped', 'message' => 'Database setup dilewati'];
        }

        return $this->runSection('Setup Database', function () {
            if ($this->option('fresh')) {
                Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
                return ['status' => 'success', 'message' => 'Database direset dan di-seed ulang'];
            } else {
                Artisan::call('migrate', ['--seed' => true, '--force' => true]);
                return ['status' => 'success', 'message' => 'Migration & seeding selesai'];
            }
        });
    }

    private function setupAssets()
    {
        if ($this->option('no-npm')) {
            return ['status' => 'skipped', 'message' => 'Asset build dilewati'];
        }

        return $this->runSection('Build Frontend Assets', function () {
            $this->execProcess(['npm', 'ci', '--silent']);
            $this->execProcess(['npm', 'run', 'build', '--silent']);
            return ['status' => 'success', 'message' => 'Assets berhasil dibuild'];
        });
    }

    private function optimizeApplication()
    {
        return $this->runSection('Application Optimization', function () {
            Artisan::call('optimize:clear');
            Artisan::call('optimize');
            Artisan::call('event:cache');
            Artisan::call('view:cache');
            return ['status' => 'success', 'message' => 'Aplikasi dioptimalkan'];
        });
    }

    private function runSection($title, callable $callback)
    {
        $this->currentSection = $title;
        $this->sectionStartTime = microtime(true);

        if (!$this->option('simple')) {
            $this->showAnimatedSection($title, 'start');
        } else {
            $this->line("<fg=cyan>▶</> {$title}...");
        }

        try {
            $result = $callback();

            $duration = number_format(microtime(true) - $this->sectionStartTime, 2);
            $result['duration'] = $duration;

            if (!$this->option('simple')) {
                $this->showAnimatedSection($title, 'complete', $result);
            } else {
                $this->showSimpleResult($result, $title);
            }

            return $result;
        } catch (\Throwable $e) {
            $duration = number_format(microtime(true) - $this->sectionStartTime, 2);

            if (!$this->option('simple')) {
                $this->showAnimatedSection($title, 'error', ['duration' => $duration]);
            }

            $this->error("❌ Gagal: {$title}");
            $this->error("   {$e->getMessage()}");

            return ['status' => 'error', 'message' => $e->getMessage(), 'duration' => $duration];
        }
    }

    private function showAnimatedSection($title, $state, $result = null)
    {
        static $lineCount = 0;

        // Clear previous animation lines
        for ($i = 0; $i < $lineCount; $i++) {
            $this->output->write("\033[1A\033[2K");
        }

        $spinner = $this->spinnerChars[$this->spinnerIndex];
        $this->spinnerIndex = ($this->spinnerIndex + 1) % count($this->spinnerChars);

        $lines = [];
        $currentLine = '';

        switch ($state) {
            case 'start':
                $currentLine = "<fg=yellow>{$spinner}</> <fg=cyan>{$title}</> <fg=gray>...</>";
                break;

            case 'complete':
                $icon = $result['status'] === 'success' ? '✅' : ($result['status'] === 'skipped' ? '⚡' : '⚠️');
                $color = $result['status'] === 'success' ? 'green' : ($result['status'] === 'skipped' ? 'yellow' : 'blue');
                $duration = $result['duration'] ?? '0.00';
                $currentLine = "{$icon} <fg={$color}>{$title}</> <fg=gray>({$duration}s)</>";
                if (isset($result['message'])) {
                    $lines[] = "   <fg=gray>{$result['message']}</>";
                }
                break;

            case 'error':
                $duration = $result['duration'] ?? '0.00';
                $currentLine = "❌ <fg=red>{$title}</> <fg=gray>({$duration}s)</>";
                break;
        }

        array_unshift($lines, $currentLine);
        $lineCount = count($lines);

        foreach ($lines as $line) {
            $this->line($line);
        }
    }

    private function showSimpleResult($result, $title)
    {
        $icon = match ($result['status']) {
            'success' => '✅',
            'skipped' => '⚡',
            'warning' => '⚠️',
            'error' => '❌',
            default => '🔹'
        };

        $color = match ($result['status']) {
            'success' => 'green',
            'skipped' => 'yellow',
            'warning' => 'blue',
            'error' => 'red',
            default => 'gray'
        };

        $duration = $result['duration'] ?? '0.00';
        $this->line("{$icon} <fg={$color}>{$title}</> <fg=gray>({$duration}s)</>");

        if (isset($result['message'])) {
            $this->line("   <fg=gray>{$result['message']}</>");
        }
    }

    private function showCompletion($results)
    {
        $totalTime = number_format(microtime(true) - $this->startTime, 2);
        $successCount = count(array_filter($results, fn($r) => $r['status'] === 'success'));
        $skippedCount = count(array_filter($results, fn($r) => $r['status'] === 'skipped'));
        $errorCount = count(array_filter($results, fn($r) => $r['status'] === 'error'));

        $this->line("\n<fg=blue>╔══════════════════════════════════════════════════════════════╗</>");
        $this->line("<fg=blue>║</> <fg=green;options=bold>✅ SETUP COMPLETE</>                                      <fg=blue>║</>");
        $this->line("<fg=blue>╠══════════════════════════════════════════════════════════════╣</>");
        $this->line("<fg=blue>║</> <fg=white>Ringkasan:</>                                              <fg=blue>║</>");
        $this->line("<fg=blue>║</>   <fg=green>✅ {$successCount} berhasil</>  <fg=yellow>⚡ {$skippedCount} dilewati</>  <fg=red>❌ {$errorCount} gagal</>     <fg=blue>║</>");
        $this->line("<fg=blue>║</>   <fg=gray>Total waktu: {$totalTime} detik</>                          <fg=blue>║</>");
        $this->line("<fg=blue>╚══════════════════════════════════════════════════════════════╝</>");

        if ($errorCount === 0) {
            $this->line("\n<fg=green;options=bold>🎉 Proyek siap digunakan! Jalankan:</>");
            $this->line("  <fg=cyan>php artisan serve</>          <fg=gray># Untuk development server</>");
            $this->line("  <fg=cyan>php artisan project:serve</>  <fg=gray># Dengan hot reload</>");
        } else {
            $this->line("\n<fg=yellow;options=bold>⚠️  Beberapa tahap gagal. Periksa error di atas.</>");
        }
    }

    protected function execProcess(array $command)
    {
        if ($this->option('simple')) {
            $this->line("   <fg=gray>$ " . implode(' ', $command) . "</>");
        }

        if (is_array($command)) {
            $process = new Process($command, base_path());
        } else {
            $process = Process::fromShellCommandline($command, base_path());
        }

        $process->setTimeout(300); // 5 minutes timeout

        // Untuk mode animasi, kita tampilkan output real-time
        if (!$this->option('simple')) {
            $process->run(function ($type, $buffer) {
                $lines = explode("\n", trim($buffer));
                foreach ($lines as $line) {
                    if (!empty(trim($line))) {
                        $this->output->write("   <fg=gray>{$line}</>\n");
                    }
                }
            });
        } else {
            $process->run();
        }

        if (!$process->isSuccessful()) {
            throw new \RuntimeException("Command failed: " . $process->getErrorOutput());
        }
    }
}
