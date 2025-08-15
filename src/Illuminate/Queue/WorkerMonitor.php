<?php

namespace Illuminate\Queue;

use Illuminate\Support\Facades\Log;

class WorkerMonitor
{
    /**
     * Worker statistics.
     *
     * @var array
     */
    protected $statistics = [];

    /**
     * Memory usage threshold (in MB).
     *
     * @var int
     */
    protected $memoryThreshold;

    /**
     * CPU usage threshold (percentage).
     *
     * @var float
     */
    protected $cpuThreshold;

    /**
     * Create a new worker monitor instance.
     *
     * @param  int  $memoryThreshold
     * @param  float  $cpuThreshold
     */
    public function __construct($memoryThreshold = 128, $cpuThreshold = 80.0)
    {
        $this->memoryThreshold = $memoryThreshold;
        $this->cpuThreshold = $cpuThreshold;
    }

    /**
     * Monitor worker health and return workers that need restart.
     *
     * @param  array  $workers
     * @return array
     */
    public function checkWorkerHealth(array $workers)
    {
        $unhealthyWorkers = [];

        foreach ($workers as $index => $worker) {
            $health = $this->checkSingleWorker($worker);
            
            if (! $health['healthy']) {
                $unhealthyWorkers[] = [
                    'index' => $index,
                    'worker' => $worker,
                    'reasons' => $health['reasons'],
                ];
            }

            $this->updateStatistics($index, $worker, $health);
        }

        return $unhealthyWorkers;
    }

    /**
     * Check the health of a single worker.
     *
     * @param  array  $worker
     * @return array
     */
    protected function checkSingleWorker(array $worker)
    {
        $reasons = [];
        $healthy = true;

        // Check if process is running
        if (! $this->isProcessRunning($worker['pid'])) {
            $healthy = false;
            $reasons[] = 'Process not running';
        }

        // Check memory usage
        $memoryUsage = $this->getProcessMemoryUsage($worker['pid']);
        if ($memoryUsage > $this->memoryThreshold) {
            $healthy = false;
            $reasons[] = "Memory usage exceeded: {$memoryUsage}MB > {$this->memoryThreshold}MB";
        }

        // Check uptime (restart if running too long)
        $uptime = microtime(true) - $worker['started_at'];
        $maxUptime = 3600; // 1 hour
        if ($uptime > $maxUptime) {
            $healthy = false;
            $reasons[] = "Uptime exceeded: " . round($uptime / 60, 2) . " minutes";
        }

        // Check for zombie state
        if ($this->isZombieProcess($worker['pid'])) {
            $healthy = false;
            $reasons[] = 'Process is in zombie state';
        }

        return [
            'healthy' => $healthy,
            'reasons' => $reasons,
            'memory_usage' => $memoryUsage,
            'uptime' => $uptime,
        ];
    }

    /**
     * Check if a process is running.
     *
     * @param  int  $pid
     * @return bool
     */
    protected function isProcessRunning($pid)
    {
        return posix_kill($pid, 0);
    }

    /**
     * Get memory usage of a process in MB.
     *
     * @param  int  $pid
     * @return float
     */
    protected function getProcessMemoryUsage($pid)
    {
        $statusFile = "/proc/{$pid}/status";
        
        if (! file_exists($statusFile)) {
            return 0;
        }

        $content = file_get_contents($statusFile);
        
        if (preg_match('/VmRSS:\s+(\d+)\s+kB/', $content, $matches)) {
            return round($matches[1] / 1024, 2); // Convert KB to MB
        }

        return 0;
    }

    /**
     * Check if a process is in zombie state.
     *
     * @param  int  $pid
     * @return bool
     */
    protected function isZombieProcess($pid)
    {
        $statusFile = "/proc/{$pid}/stat";
        
        if (! file_exists($statusFile)) {
            return false;
        }

        $content = file_get_contents($statusFile);
        $parts = explode(' ', $content);
        
        // Third field is process state, 'Z' indicates zombie
        return isset($parts[2]) && $parts[2] === 'Z';
    }

    /**
     * Update worker statistics.
     *
     * @param  int  $index
     * @param  array  $worker
     * @param  array  $health
     * @return void
     */
    protected function updateStatistics($index, array $worker, array $health)
    {
        $this->statistics[$index] = [
            'pid' => $worker['pid'],
            'started_at' => $worker['started_at'],
            'jobs_processed' => $worker['jobs_processed'] ?? 0,
            'memory_usage' => $health['memory_usage'],
            'uptime' => $health['uptime'],
            'healthy' => $health['healthy'],
            'last_check' => microtime(true),
        ];
    }

    /**
     * Get comprehensive worker statistics.
     *
     * @return array
     */
    public function getStatistics()
    {
        return [
            'workers' => $this->statistics,
            'summary' => $this->getSummaryStatistics(),
        ];
    }

    /**
     * Get summary statistics for all workers.
     *
     * @return array
     */
    protected function getSummaryStatistics()
    {
        if (empty($this->statistics)) {
            return [
                'total_workers' => 0,
                'healthy_workers' => 0,
                'unhealthy_workers' => 0,
                'total_jobs_processed' => 0,
                'average_memory_usage' => 0,
                'average_uptime' => 0,
            ];
        }

        $totalWorkers = count($this->statistics);
        $healthyWorkers = array_filter($this->statistics, fn($worker) => $worker['healthy']);
        $totalJobs = array_sum(array_column($this->statistics, 'jobs_processed'));
        $totalMemory = array_sum(array_column($this->statistics, 'memory_usage'));
        $totalUptime = array_sum(array_column($this->statistics, 'uptime'));

        return [
            'total_workers' => $totalWorkers,
            'healthy_workers' => count($healthyWorkers),
            'unhealthy_workers' => $totalWorkers - count($healthyWorkers),
            'total_jobs_processed' => $totalJobs,
            'average_memory_usage' => round($totalMemory / $totalWorkers, 2),
            'average_uptime' => round($totalUptime / $totalWorkers, 2),
        ];
    }

    /**
     * Generate a health report.
     *
     * @return array
     */
    public function generateHealthReport()
    {
        $report = [
            'timestamp' => date('Y-m-d H:i:s'),
            'statistics' => $this->getStatistics(),
            'thresholds' => [
                'memory' => $this->memoryThreshold,
                'cpu' => $this->cpuThreshold,
            ],
        ];

        return $report;
    }

    /**
     * Log worker statistics to the application log.
     *
     * @return void
     */
    public function logStatistics()
    {
        $summary = $this->getSummaryStatistics();
        
        Log::info('Worker Statistics', [
            'total_workers' => $summary['total_workers'],
            'healthy_workers' => $summary['healthy_workers'],
            'unhealthy_workers' => $summary['unhealthy_workers'],
            'total_jobs_processed' => $summary['total_jobs_processed'],
            'average_memory_usage' => $summary['average_memory_usage'] . 'MB',
            'average_uptime' => round($summary['average_uptime'] / 60, 2) . ' minutes',
        ]);
    }

    /**
     * Set memory threshold.
     *
     * @param  int  $threshold
     * @return void
     */
    public function setMemoryThreshold($threshold)
    {
        $this->memoryThreshold = $threshold;
    }

    /**
     * Set CPU threshold.
     *
     * @param  float  $threshold
     * @return void
     */
    public function setCpuThreshold($threshold)
    {
        $this->cpuThreshold = $threshold;
    }

    /**
     * Reset all statistics.
     *
     * @return void
     */
    public function reset()
    {
        $this->statistics = [];
    }
}