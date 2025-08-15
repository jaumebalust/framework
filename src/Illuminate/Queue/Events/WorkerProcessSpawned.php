<?php

namespace Illuminate\Queue\Events;

class WorkerProcessSpawned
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
     * The timestamp when the worker was spawned.
     *
     * @var float
     */
    public $timestamp;

    /**
     * Create a new event instance.
     *
     * @param  int  $pid
     * @param  int  $workerIndex
     * @param  string  $connectionName
     * @param  string  $queue
     */
    public function __construct($pid, $workerIndex, $connectionName, $queue)
    {
        $this->pid = $pid;
        $this->workerIndex = $workerIndex;
        $this->connectionName = $connectionName;
        $this->queue = $queue;
        $this->timestamp = microtime(true);
    }
}