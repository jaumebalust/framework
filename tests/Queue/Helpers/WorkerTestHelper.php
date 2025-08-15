<?php

namespace Illuminate\Tests\Queue\Helpers;

use Illuminate\Queue\WorkerOptions;

class WorkerTestHelper
{
    /**
     * Create worker options for testing.
     *
     * @param  array  $overrides
     * @return \Illuminate\Queue\WorkerOptions
     */
    public static function createWorkerOptions(array $overrides = []): WorkerOptions
    {
        $defaults = [
            'name' => 'test-worker',
            'backoff' => 0,
            'memory' => 128,
            'timeout' => 60,
            'sleep' => 1, // Faster for testing
            'maxTries' => 1,
            'force' => false,
            'stopWhenEmpty' => true, // Stop quickly for tests
            'maxJobs' => 10, // Limit jobs for tests
            'maxTime' => 30, // Limit time for tests
            'rest' => 0,
            'workers' => 1,
            'workerTimeout' => 60,
            'workerMemory' => 128,
            'loadBalance' => 'round-robin',
        ];

        $config = array_merge($defaults, $overrides);

        return new WorkerOptions(
            $config['name'],
            $config['backoff'],
            $config['memory'],
            $config['timeout'],
            $config['sleep'],
            $config['maxTries'],
            $config['force'],
            $config['stopWhenEmpty'],
            $config['maxJobs'],
            $config['maxTime'],
            $config['rest'],
            $config['workers'],
            $config['workerTimeout'],
            $config['workerMemory'],
            $config['loadBalance']
        );
    }

    /**
     * Create parallel worker options for testing.
     *
     * @param  int  $workers
     * @param  array  $overrides
     * @return \Illuminate\Queue\WorkerOptions
     */
    public static function createParallelWorkerOptions(int $workers = 4, array $overrides = []): WorkerOptions
    {
        return self::createWorkerOptions(array_merge([
            'workers' => $workers,
            'workerTimeout' => 30,
            'maxTime' => 30,
            'maxJobs' => 5,
        ], $overrides));
    }

    /**
     * Create a mock worker array for testing.
     *
     * @param  int  $count
     * @param  array  $overrides
     * @return array
     */
    public static function createMockWorkers(int $count = 3, array $overrides = []): array
    {
        $workers = [];
        $baseTime = microtime(true);

        for ($i = 0; $i < $count; $i++) {
            $workers[$i] = array_merge([
                'pid' => 12345 + $i,
                'started_at' => $baseTime - ($i * 100), // Stagger start times
                'jobs_processed' => $i * 10,
                'memory_usage' => 64 + ($i * 16),
            ], $overrides);
        }

        return $workers;
    }

    /**
     * Create a mock worker statistics array.
     *
     * @param  int  $totalWorkers
     * @param  int  $healthyWorkers
     * @return array
     */
    public static function createMockStatistics(int $totalWorkers = 3, int $healthyWorkers = 2): array
    {
        $workers = [];
        $totalJobs = 0;
        $totalMemory = 0;
        $totalUptime = 0;

        for ($i = 0; $i < $totalWorkers; $i++) {
            $jobsProcessed = ($i + 1) * 25;
            $memoryUsage = 64 + ($i * 32);
            $uptime = 1800 + ($i * 600);

            $workers[$i] = [
                'pid' => 12345 + $i,
                'started_at' => microtime(true) - $uptime,
                'jobs_processed' => $jobsProcessed,
                'memory_usage' => $memoryUsage,
                'uptime' => $uptime,
                'healthy' => $i < $healthyWorkers,
                'last_check' => microtime(true),
            ];

            $totalJobs += $jobsProcessed;
            $totalMemory += $memoryUsage;
            $totalUptime += $uptime;
        }

        return [
            'workers' => $workers,
            'summary' => [
                'total_workers' => $totalWorkers,
                'healthy_workers' => $healthyWorkers,
                'unhealthy_workers' => $totalWorkers - $healthyWorkers,
                'total_jobs_processed' => $totalJobs,
                'average_memory_usage' => $totalWorkers > 0 ? round($totalMemory / $totalWorkers, 2) : 0,
                'average_uptime' => $totalWorkers > 0 ? round($totalUptime / $totalWorkers, 2) : 0,
            ],
        ];
    }

    /**
     * Check if PCNTL functions are available.
     *
     * @return bool
     */
    public static function pcntlAvailable(): bool
    {
        return extension_loaded('pcntl') && function_exists('pcntl_fork');
    }

    /**
     * Skip test if PCNTL is not available.
     *
     * @param  \PHPUnit\Framework\TestCase  $test
     * @return void
     */
    public static function requiresPcntl($test): void
    {
        if (! self::pcntlAvailable()) {
            $test->markTestSkipped('PCNTL extension is required for this test');
        }
    }

    /**
     * Create a temporary process for testing.
     *
     * @param  callable  $callback
     * @return int|null Process ID or null if fork failed
     */
    public static function createTestProcess(callable $callback): ?int
    {
        if (! self::pcntlAvailable()) {
            return null;
        }

        $pid = pcntl_fork();

        if ($pid === -1) {
            return null;
        }

        if ($pid === 0) {
            // Child process
            $callback();
            exit(0);
        }

        return $pid;
    }

    /**
     * Wait for a process to exit.
     *
     * @param  int  $pid
     * @param  int  $timeout
     * @return int|null Exit status or null if timeout
     */
    public static function waitForProcess(int $pid, int $timeout = 5): ?int
    {
        if (! self::pcntlAvailable()) {
            return null;
        }

        $endTime = time() + $timeout;

        while (time() < $endTime) {
            $status = null;
            $result = pcntl_waitpid($pid, $status, WNOHANG);

            if ($result === $pid) {
                return pcntl_wexitstatus($status);
            }

            if ($result === -1) {
                return null;
            }

            usleep(100000); // 100ms
        }

        // Timeout - kill the process
        posix_kill($pid, SIGKILL);
        pcntl_waitpid($pid, $status, 0);

        return null;
    }

    /**
     * Create a test configuration array.
     *
     * @param  array  $overrides
     * @return array
     */
    public static function createTestConfig(array $overrides = []): array
    {
        return array_merge([
            'queue' => [
                'default' => 'database',
                'connections' => [
                    'database' => [
                        'driver' => 'database',
                        'table' => 'jobs',
                        'queue' => 'default',
                        'retry_after' => 90,
                    ],
                    'redis' => [
                        'driver' => 'redis',
                        'connection' => 'default',
                        'queue' => 'default',
                        'retry_after' => 90,
                    ],
                ],
                'output_timezone' => 'UTC',
            ],
        ], $overrides);
    }

    /**
     * Assert that worker options have expected parallel values.
     *
     * @param  \Illuminate\Queue\WorkerOptions  $options
     * @param  int  $expectedWorkers
     * @param  string  $expectedLoadBalance
     * @return void
     */
    public static function assertParallelOptions(WorkerOptions $options, int $expectedWorkers, string $expectedLoadBalance = 'round-robin'): void
    {
        assert($options->workers === $expectedWorkers, "Expected {$expectedWorkers} workers, got {$options->workers}");
        assert($options->loadBalance === $expectedLoadBalance, "Expected load balance '{$expectedLoadBalance}', got '{$options->loadBalance}'");
        assert($options->workers > 1 ? $options->workerTimeout > 0 : true, "Worker timeout should be set for parallel workers");
        assert($options->workers > 1 ? $options->workerMemory > 0 : true, "Worker memory should be set for parallel workers");
    }

    /**
     * Format bytes to human readable format.
     *
     * @param  int  $bytes
     * @return string
     */
    public static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unitIndex = 0;

        while ($bytes >= 1024 && $unitIndex < count($units) - 1) {
            $bytes /= 1024;
            $unitIndex++;
        }

        return round($bytes, 2) . ' ' . $units[$unitIndex];
    }

    /**
     * Generate a unique worker name.
     *
     * @param  string  $prefix
     * @return string
     */
    public static function generateWorkerName(string $prefix = 'test-worker'): string
    {
        return $prefix . '-' . uniqid();
    }
}