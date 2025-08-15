<?php

namespace Illuminate\Queue;

class LoadBalancer
{
    /**
     * The load balancing strategy.
     *
     * @var string
     */
    protected $strategy;

    /**
     * Round-robin counter.
     *
     * @var int
     */
    protected $roundRobinCounter = 0;

    /**
     * Queue assignments for queue-based strategy.
     *
     * @var array
     */
    protected $queueAssignments = [];

    /**
     * Create a new load balancer instance.
     *
     * @param  string  $strategy
     */
    public function __construct($strategy = 'round-robin')
    {
        $this->strategy = $strategy;
    }

    /**
     * Determine which worker should handle the next job.
     *
     * @param  array  $workers
     * @param  string|null  $queue
     * @return int|null
     */
    public function selectWorker(array $workers, $queue = null)
    {
        if (empty($workers)) {
            return null;
        }

        switch ($this->strategy) {
            case 'round-robin':
                return $this->roundRobinSelection($workers);
            case 'queue-based':
                return $this->queueBasedSelection($workers, $queue);
            case 'least-busy':
                return $this->leastBusySelection($workers);
            case 'random':
                return $this->randomSelection($workers);
            default:
                return $this->roundRobinSelection($workers);
        }
    }

    /**
     * Round-robin worker selection.
     *
     * @param  array  $workers
     * @return int
     */
    protected function roundRobinSelection(array $workers)
    {
        $workerIndexes = array_keys($workers);
        $selectedIndex = $workerIndexes[$this->roundRobinCounter % count($workerIndexes)];
        $this->roundRobinCounter++;
        
        return $selectedIndex;
    }

    /**
     * Queue-based worker selection.
     *
     * @param  array  $workers
     * @param  string|null  $queue
     * @return int
     */
    protected function queueBasedSelection(array $workers, $queue = null)
    {
        if (! $queue) {
            return $this->roundRobinSelection($workers);
        }

        // If no assignment exists for this queue, assign it to a worker
        if (! isset($this->queueAssignments[$queue])) {
            $workerIndexes = array_keys($workers);
            $this->queueAssignments[$queue] = $workerIndexes[array_rand($workerIndexes)];
        }

        $assignedWorker = $this->queueAssignments[$queue];

        // If assigned worker is not available, reassign
        if (! isset($workers[$assignedWorker])) {
            $workerIndexes = array_keys($workers);
            $this->queueAssignments[$queue] = $workerIndexes[array_rand($workerIndexes)];
            return $this->queueAssignments[$queue];
        }

        return $assignedWorker;
    }

    /**
     * Least busy worker selection.
     *
     * @param  array  $workers
     * @return int
     */
    protected function leastBusySelection(array $workers)
    {
        $leastBusyWorker = null;
        $leastJobs = PHP_INT_MAX;

        foreach ($workers as $index => $worker) {
            $jobsProcessed = $worker['jobs_processed'] ?? 0;
            if ($jobsProcessed < $leastJobs) {
                $leastJobs = $jobsProcessed;
                $leastBusyWorker = $index;
            }
        }

        return $leastBusyWorker;
    }

    /**
     * Random worker selection.
     *
     * @param  array  $workers
     * @return int
     */
    protected function randomSelection(array $workers)
    {
        $workerIndexes = array_keys($workers);
        return $workerIndexes[array_rand($workerIndexes)];
    }

    /**
     * Get the current strategy.
     *
     * @return string
     */
    public function getStrategy()
    {
        return $this->strategy;
    }

    /**
     * Set the load balancing strategy.
     *
     * @param  string  $strategy
     * @return void
     */
    public function setStrategy($strategy)
    {
        $this->strategy = $strategy;
    }

    /**
     * Get queue assignments for queue-based strategy.
     *
     * @return array
     */
    public function getQueueAssignments()
    {
        return $this->queueAssignments;
    }

    /**
     * Reset the load balancer state.
     *
     * @return void
     */
    public function reset()
    {
        $this->roundRobinCounter = 0;
        $this->queueAssignments = [];
    }
}