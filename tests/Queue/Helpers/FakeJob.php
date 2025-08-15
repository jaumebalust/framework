<?php

namespace Illuminate\Tests\Queue\Helpers;

use Illuminate\Contracts\Queue\Job;

class FakeJob implements Job
{
    private $payload;
    private $attempts;
    private $deleted = false;
    private $released = false;
    private $failed = false;
    private $uuid;
    private $connectionName;
    private $queue;

    public function __construct(
        $payload = '{"job":"TestJob","data":{}}',
        $attempts = 1,
        $connectionName = 'database',
        $queue = 'default'
    ) {
        $this->payload = $payload;
        $this->attempts = $attempts;
        $this->connectionName = $connectionName;
        $this->queue = $queue;
        $this->uuid = uniqid();
    }

    public function getJobId()
    {
        return 'fake-job-' . $this->uuid;
    }

    public function getRawBody()
    {
        return $this->payload;
    }

    public function attempts()
    {
        return $this->attempts;
    }

    public function delete()
    {
        $this->deleted = true;
    }

    public function isDeleted()
    {
        return $this->deleted;
    }

    public function release($delay = 0)
    {
        $this->released = true;
    }

    public function isReleased()
    {
        return $this->released;
    }

    public function markAsFailed()
    {
        $this->failed = true;
    }

    public function hasFailed()
    {
        return $this->failed;
    }

    public function timeout()
    {
        return 60;
    }

    public function retryUntil()
    {
        return null;
    }

    public function getConnectionName()
    {
        return $this->connectionName;
    }

    public function getQueue()
    {
        return $this->queue;
    }

    public function resolveName()
    {
        $payload = json_decode($this->payload, true);
        return $payload['job'] ?? 'Unknown';
    }

    public function uuid()
    {
        return $this->uuid;
    }

    public function payload()
    {
        return json_decode($this->payload, true);
    }

    public function fire()
    {
        // Simulate job execution
        usleep(10000); // 10ms
    }

    public function setAttempts($attempts)
    {
        $this->attempts = $attempts;
        return $this;
    }

    public function setConnectionName($connectionName)
    {
        $this->connectionName = $connectionName;
        return $this;
    }

    public function setQueue($queue)
    {
        $this->queue = $queue;
        return $this;
    }
}