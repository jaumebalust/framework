<?php

namespace Illuminate\Queue\Events;

class WorkerProcessStopped
{
    /**
     * The worker process ID.
     *
     * @var int
     */
    public $pid;

    /**
     * The worker index.
     *
     * @var int
     */
    public $workerIndex;

    /**
     * The connection name.
     *
     * @var string
     */
    public $connectionName;

    /**
     * The queue name.
     *
     * @var string
     */
    public $queue;

    /**
     * The exit status of the worker process.
     *
     * @var int
     */
    public $exitStatus;

    /**
     * The timestamp when the worker was stopped.
     *
     * @var float
     */
    public $timestamp;

    /**
     * The total jobs processed by this worker.
     *
     * @var int
     */
    public $jobsProcessed;

    /**
     * Create a new event instance.
     *
     * @param  int  $pid
     * @param  int  $workerIndex
     * @param  string  $connectionName
     * @param  string  $queue
     * @param  int  $exitStatus
     * @param  int  $jobsProcessed
     */
    public function __construct($pid, $workerIndex, $connectionName, $queue, $exitStatus = 0, $jobsProcessed = 0)
    {
        $this->pid = $pid;
        $this->workerIndex = $workerIndex;
        $this->connectionName = $connectionName;
        $this->queue = $queue;
        $this->exitStatus = $exitStatus;
        $this->jobsProcessed = $jobsProcessed;
        $this->timestamp = microtime(true);
    }
}