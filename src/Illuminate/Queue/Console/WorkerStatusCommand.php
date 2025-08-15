<?php

namespace Illuminate\Queue\Console;

use Illuminate\Console\Command;
use Illuminate\Queue\WorkerMonitor;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'queue:worker-status')]
class WorkerStatusCommand extends Command
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $signature = 'queue:worker-status
                            {--json : Output the worker status as JSON}
                            {--watch : Continuously watch worker status}
                            {--interval=5 : Refresh interval for watch mode}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Display the status of queue workers';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $monitor = new WorkerMonitor();

        if ($this->option('watch')) {
            return $this->watchWorkerStatus($monitor);
        }

        return $this->displayWorkerStatus($monitor);
    }

    /**
     * Display worker status once.
     *
     * @param  \Illuminate\Queue\WorkerMonitor  $monitor
     * @return int
     */
    protected function displayWorkerStatus(WorkerMonitor $monitor)
    {
        $statistics = $monitor->getStatistics();

        if ($this->option('json')) {
            $this->line(json_encode($statistics, JSON_PRETTY_PRINT));
            return 0;
        }

        $this->displayStatusTable($statistics);
        return 0;
    }

    /**
     * Watch worker status continuously.
     *
     * @param  \Illuminate\Queue\WorkerMonitor  $monitor
     * @return int
     */
    protected function watchWorkerStatus(WorkerMonitor $monitor)
    {
        $interval = max(1, $this->option('interval'));

        $this->info("Watching worker status (refresh every {$interval}s). Press Ctrl+C to stop.");
        $this->newLine();

        while (true) {
            // Clear screen
            system('clear');

            $this->info("Queue Worker Status - " . date('Y-m-d H:i:s'));
            $this->newLine();

            $statistics = $monitor->getStatistics();
            $this->displayStatusTable($statistics);

            sleep($interval);
        }

        return 0;
    }

    /**
     * Display the status table.
     *
     * @param  array  $statistics
     * @return void
     */
    protected function displayStatusTable(array $statistics)
    {
        $summary = $statistics['summary'];
        $workers = $statistics['workers'];

        // Display summary
        $this->info('Summary:');
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Workers', $summary['total_workers']],
                ['Healthy Workers', $summary['healthy_workers']],
                ['Unhealthy Workers', $summary['unhealthy_workers']],
                ['Total Jobs Processed', number_format($summary['total_jobs_processed'])],
                ['Average Memory Usage', $summary['average_memory_usage'] . ' MB'],
                ['Average Uptime', $this->formatUptime($summary['average_uptime'])],
            ]
        );

        $this->newLine();

        if (empty($workers)) {
            $this->warn('No workers currently running.');
            return;
        }

        // Display individual worker details
        $this->info('Worker Details:');
        $rows = [];

        foreach ($workers as $worker) {
            $rows[] = [
                $worker['pid'],
                $worker['healthy'] ? '<info>✓</info>' : '<error>✗</error>',
                number_format($worker['jobs_processed']),
                $worker['memory_usage'] . ' MB',
                $this->formatUptime($worker['uptime']),
                date('H:i:s', $worker['started_at']),
            ];
        }

        $this->table(
            ['PID', 'Status', 'Jobs Processed', 'Memory', 'Uptime', 'Started At'],
            $rows
        );
    }

    /**
     * Format uptime in a human-readable format.
     *
     * @param  float  $uptime
     * @return string
     */
    protected function formatUptime($uptime)
    {
        $hours = floor($uptime / 3600);
        $minutes = floor(($uptime % 3600) / 60);
        $seconds = floor($uptime % 60);

        if ($hours > 0) {
            return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
        }

        return sprintf('%02d:%02d', $minutes, $seconds);
    }
}