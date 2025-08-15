<?php

namespace Illuminate\Queue;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\WorkerProcessSpawned;
use Illuminate\Queue\Events\WorkerProcessStopped;
use Illuminate\Queue\LoadBalancer;
use Illuminate\Queue\WorkerMonitor;
use Illuminate\Support\Facades\Log;

class ParallelWorkerManager
{
    /**
     * The event dispatcher instance.
     *
     * @var \Illuminate\Contracts\Events\Dispatcher
     */
    protected $events;

    /**
     * The worker instance.
     *
     * @var \Illuminate\Queue\Worker
     */
    protected $worker;

    /**
     * Array of spawned worker processes.
     *
     * @var array
     */
    protected $workers = [];

    /**
     * The master process ID.
     *
     * @var int
     */
    protected $masterPid;

    /**
     * Indicates if the manager should shutdown.
     *
     * @var bool
     */
    protected $shouldShutdown = false;

    /**
     * The connection name.
     *
     * @var string
     */
    protected $connectionName;

    /**
     * The queue name.
     *
     * @var string
     */
    protected $queue;

    /**
     * The worker options.
     *
     * @var \Illuminate\Queue\WorkerOptions
     */
    protected $options;

    /**
     * The load balancer instance.
     *
     * @var \Illuminate\Queue\LoadBalancer
     */
    protected $loadBalancer;

    /**
     * The worker monitor instance.
     *
     * @var \Illuminate\Queue\WorkerMonitor
     */
    protected $monitor;

    /**
     * Create a new parallel worker manager.
     *
     * @param  \Illuminate\Queue\Worker  $worker
     * @param  \Illuminate\Contracts\Events\Dispatcher  $events
     */
    public function __construct(Worker $worker, Dispatcher $events)
    {
        $this->worker = $worker;
        $this->events = $events;
        $this->masterPid = getmypid();
        $this->loadBalancer = new LoadBalancer();
        $this->monitor = new WorkerMonitor();
    }

    /**
     * Start parallel workers for the given connection and queue.
     *
     * @param  string  $connectionName
     * @param  string  $queue
     * @param  \Illuminate\Queue\WorkerOptions  $options
     * @return int
     */
    public function daemon($connectionName, $queue, WorkerOptions $options)
    {
        if (! $this->supportsParallelProcessing()) {
            throw new \RuntimeException('Parallel processing requires PCNTL extension.');
        }

        $this->connectionName = $connectionName;
        $this->queue = $queue;
        $this->options = $options;

        // If only one worker is requested, use the regular daemon mode
        if ($options->workers <= 1) {
            return $this->worker->daemon($connectionName, $queue, $options);
        }

        // Configure load balancer and monitor
        $this->loadBalancer->setStrategy($options->loadBalance);
        $this->monitor->setMemoryThreshold($options->workerMemory);

        $this->installSignalHandlers();
        $this->spawnWorkers();

        // Master process loop - monitor workers and handle signals
        return $this->masterLoop();
    }

    /**
     * Check if parallel processing is supported.
     *
     * @return bool
     */
    protected function supportsParallelProcessing()
    {
        return extension_loaded('pcntl') && function_exists('pcntl_fork');
    }

    /**
     * Install signal handlers for graceful shutdown.
     *
     * @return void
     */
    protected function installSignalHandlers()
    {
        if (! function_exists('pcntl_signal')) {
            return;
        }

        pcntl_signal(SIGTERM, [$this, 'handleShutdownSignal']);
        pcntl_signal(SIGINT, [$this, 'handleShutdownSignal']);
        pcntl_signal(SIGUSR1, [$this, 'handleGracefulRestart']);
        pcntl_signal(SIGCHLD, [$this, 'handleChildExit']);
    }

    /**
     * Spawn the configured number of worker processes.
     *
     * @return void
     */
    protected function spawnWorkers()
    {
        for ($i = 0; $i < $this->options->workers; $i++) {
            $this->spawnWorker($i);
        }
    }

    /**
     * Spawn a single worker process.
     *
     * @param  int  $workerIndex
     * @return void
     */
    protected function spawnWorker($workerIndex)
    {
        $pid = pcntl_fork();

        if ($pid === -1) {
            throw new \RuntimeException('Failed to fork worker process.');
        }

        if ($pid === 0) {
            // Child process - become a worker
            $this->runChildWorker($workerIndex);
            exit(0);
        }

        // Parent process - track the worker
        $this->workers[$workerIndex] = [
            'pid' => $pid,
            'started_at' => microtime(true),
            'jobs_processed' => 0,
            'memory_usage' => 0,
        ];

        $this->events->dispatch(new WorkerProcessSpawned(
            $pid, $workerIndex, $this->connectionName, $this->queue
        ));

        Log::info("Spawned worker process", [
            'pid' => $pid,
            'worker_index' => $workerIndex,
            'connection' => $this->connectionName,
            'queue' => $this->queue,
        ]);
    }

    /**
     * Run the child worker process.
     *
     * @param  int  $workerIndex
     * @return void
     */
    protected function runChildWorker($workerIndex)
    {
        // Set process title for easier identification
        if (function_exists('cli_set_process_title')) {
            cli_set_process_title("queue:worker #{$workerIndex}");
        }

        // Create a single-worker options instance for this child
        $childOptions = new WorkerOptions(
            $this->options->name . "#{$workerIndex}",
            $this->options->backoff,
            $this->options->workerMemory,
            $this->options->timeout,
            $this->options->sleep,
            $this->options->maxTries,
            $this->options->force,
            $this->options->stopWhenEmpty,
            $this->options->maxJobs,
            $this->options->maxTime,
            $this->options->rest
        );

        // Run the worker daemon
        $this->worker->daemon($this->connectionName, $this->queue, $childOptions);
    }

    /**
     * Master process monitoring loop.
     *
     * @return int
     */
    protected function masterLoop()
    {
        while (! $this->shouldShutdown) {
            // Process any pending signals
            if (function_exists('pcntl_signal_dispatch')) {
                pcntl_signal_dispatch();
            }

            // Check worker health and restart if necessary
            $this->checkWorkerHealth();

            // Sleep briefly to avoid busy waiting
            usleep(100000); // 100ms
        }

        return $this->shutdown();
    }

    /**
     * Check the health of worker processes and restart if necessary.
     *
     * @return void
     */
    protected function checkWorkerHealth()
    {
        $unhealthyWorkers = $this->monitor->checkWorkerHealth($this->workers);

        foreach ($unhealthyWorkers as $unhealthyWorker) {
            $index = $unhealthyWorker['index'];
            $worker = $unhealthyWorker['worker'];
            $reasons = $unhealthyWorker['reasons'];

            Log::warning("Unhealthy worker detected", [
                'pid' => $worker['pid'],
                'worker_index' => $index,
                'reasons' => $reasons,
            ]);

            // Kill the unhealthy worker
            posix_kill($worker['pid'], SIGKILL);
            unset($this->workers[$index]);

            // Respawn the worker if not shutting down
            if (! $this->shouldShutdown) {
                $this->spawnWorker($index);
            }
        }

        // Log statistics periodically
        static $lastLogTime = 0;
        if (microtime(true) - $lastLogTime > 300) { // Every 5 minutes
            $this->monitor->logStatistics();
            $lastLogTime = microtime(true);
        }
    }

    /**
     * Check if a process is still running.
     *
     * @param  int  $pid
     * @return bool
     */
    protected function isProcessRunning($pid)
    {
        return posix_kill($pid, 0);
    }

    /**
     * Handle shutdown signals.
     *
     * @param  int  $signal
     * @return void
     */
    public function handleShutdownSignal($signal)
    {
        Log::info("Received shutdown signal", ['signal' => $signal]);
        $this->shouldShutdown = true;
    }

    /**
     * Handle graceful restart signal.
     *
     * @param  int  $signal
     * @return void
     */
    public function handleGracefulRestart($signal)
    {
        Log::info("Received graceful restart signal", ['signal' => $signal]);
        $this->restartWorkers();
    }

    /**
     * Handle child process exit.
     *
     * @param  int  $signal
     * @return void
     */
    public function handleChildExit($signal)
    {
        // Reap zombie processes
        while (($pid = pcntl_waitpid(-1, $status, WNOHANG)) > 0) {
            $workerIndex = $this->findWorkerIndexByPid($pid);
            
            if ($workerIndex !== null) {
                $this->events->dispatch(new WorkerProcessStopped(
                    $pid, $workerIndex, $this->connectionName, $this->queue,
                    pcntl_wexitstatus($status), $this->workers[$workerIndex]['jobs_processed'] ?? 0
                ));

                unset($this->workers[$workerIndex]);

                Log::info("Worker process exited", [
                    'pid' => $pid,
                    'worker_index' => $workerIndex,
                    'exit_status' => pcntl_wexitstatus($status),
                ]);
            }
        }
    }

    /**
     * Find worker index by process ID.
     *
     * @param  int  $pid
     * @return int|null
     */
    protected function findWorkerIndexByPid($pid)
    {
        foreach ($this->workers as $index => $worker) {
            if ($worker['pid'] === $pid) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Restart all worker processes.
     *
     * @return void
     */
    protected function restartWorkers()
    {
        Log::info("Restarting all worker processes");

        // Send TERM signal to all workers
        foreach ($this->workers as $worker) {
            posix_kill($worker['pid'], SIGTERM);
        }

        // Wait for workers to exit gracefully
        $timeout = microtime(true) + 30; // 30 second timeout
        while (! empty($this->workers) && microtime(true) < $timeout) {
            if (function_exists('pcntl_signal_dispatch')) {
                pcntl_signal_dispatch();
            }
            usleep(100000); // 100ms
        }

        // Force kill any remaining workers
        foreach ($this->workers as $worker) {
            posix_kill($worker['pid'], SIGKILL);
        }

        $this->workers = [];

        // Spawn new workers
        $this->spawnWorkers();
    }

    /**
     * Shutdown the parallel worker manager.
     *
     * @return int
     */
    protected function shutdown()
    {
        Log::info("Shutting down parallel worker manager");

        // Send TERM signal to all workers
        foreach ($this->workers as $worker) {
            posix_kill($worker['pid'], SIGTERM);
        }

        // Wait for workers to exit gracefully
        $timeout = microtime(true) + $this->options->workerTimeout;
        while (! empty($this->workers) && microtime(true) < $timeout) {
            if (function_exists('pcntl_signal_dispatch')) {
                pcntl_signal_dispatch();
            }
            usleep(100000); // 100ms
        }

        // Force kill any remaining workers
        foreach ($this->workers as $worker) {
            Log::warning("Force killing worker process", ['pid' => $worker['pid']]);
            posix_kill($worker['pid'], SIGKILL);
        }

        return Worker::EXIT_SUCCESS;
    }

    /**
     * Get the status of all workers.
     *
     * @return array
     */
    public function getWorkerStatus()
    {
        return $this->monitor->getStatistics();
    }

    /**
     * Get comprehensive manager status.
     *
     * @return array
     */
    public function getManagerStatus()
    {
        return [
            'master_pid' => $this->masterPid,
            'connection' => $this->connectionName,
            'queue' => $this->queue,
            'load_balancer_strategy' => $this->loadBalancer->getStrategy(),
            'queue_assignments' => $this->loadBalancer->getQueueAssignments(),
            'options' => [
                'workers' => $this->options->workers,
                'worker_timeout' => $this->options->workerTimeout,
                'worker_memory' => $this->options->workerMemory,
                'load_balance' => $this->options->loadBalance,
            ],
            'worker_statistics' => $this->monitor->getStatistics(),
        ];
    }

    /**
     * Generate a JSON status report.
     *
     * @return string
     */
    public function getStatusReport()
    {
        return json_encode($this->getManagerStatus(), JSON_PRETTY_PRINT);
    }
}