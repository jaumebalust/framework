<?php

namespace Illuminate\Tests\Queue\Events;

use Illuminate\Queue\Events\WorkerProcessStopped;
use PHPUnit\Framework\TestCase;

class WorkerProcessStoppedTest extends TestCase
{
    public function testCanCreateWorkerProcessStoppedEvent()
    {
        $pid = 12345;
        $workerIndex = 2;
        $connectionName = 'database';
        $queue = 'default';
        $exitStatus = 0;
        $jobsProcessed = 150;

        $event = new WorkerProcessStopped($pid, $workerIndex, $connectionName, $queue, $exitStatus, $jobsProcessed);

        $this->assertEquals($pid, $event->pid);
        $this->assertEquals($workerIndex, $event->workerIndex);
        $this->assertEquals($connectionName, $event->connectionName);
        $this->assertEquals($queue, $event->queue);
        $this->assertEquals($exitStatus, $event->exitStatus);
        $this->assertEquals($jobsProcessed, $event->jobsProcessed);
        $this->assertIsFloat($event->timestamp);
        $this->assertGreaterThan(0, $event->timestamp);
    }

    public function testCanCreateEventWithDefaultValues()
    {
        $event = new WorkerProcessStopped(12345, 1, 'database', 'default');

        $this->assertEquals(12345, $event->pid);
        $this->assertEquals(1, $event->workerIndex);
        $this->assertEquals('database', $event->connectionName);
        $this->assertEquals('default', $event->queue);
        $this->assertEquals(0, $event->exitStatus);
        $this->assertEquals(0, $event->jobsProcessed);
    }

    public function testTimestampIsSetAutomatically()
    {
        $before = microtime(true);
        
        $event = new WorkerProcessStopped(12345, 1, 'database', 'default');
        
        $after = microtime(true);

        $this->assertGreaterThanOrEqual($before, $event->timestamp);
        $this->assertLessThanOrEqual($after, $event->timestamp);
    }

    public function testEventWithSuccessfulExit()
    {
        $event = new WorkerProcessStopped(12345, 1, 'database', 'default', 0, 100);

        $this->assertEquals(0, $event->exitStatus);
        $this->assertEquals(100, $event->jobsProcessed);
    }

    public function testEventWithFailedExit()
    {
        $event = new WorkerProcessStopped(12345, 1, 'database', 'default', 1, 50);

        $this->assertEquals(1, $event->exitStatus);
        $this->assertEquals(50, $event->jobsProcessed);
    }

    public function testEventWithDifferentExitStatuses()
    {
        $event1 = new WorkerProcessStopped(12345, 1, 'database', 'default', 0);  // Success
        $event2 = new WorkerProcessStopped(12346, 2, 'database', 'default', 1);  // General error
        $event3 = new WorkerProcessStopped(12347, 3, 'database', 'default', 12); // Memory limit (Laravel Worker::EXIT_MEMORY_LIMIT)
        $event4 = new WorkerProcessStopped(12348, 4, 'database', 'default', 130); // Process terminated (128 + SIGTERM=2)

        $this->assertEquals(0, $event1->exitStatus);
        $this->assertEquals(1, $event2->exitStatus);
        $this->assertEquals(12, $event3->exitStatus);
        $this->assertEquals(130, $event4->exitStatus);
    }

    public function testEventWithHighJobCounts()
    {
        $event = new WorkerProcessStopped(12345, 1, 'database', 'default', 0, 10000);

        $this->assertEquals(10000, $event->jobsProcessed);
    }

    public function testEventPropertiesArePublic()
    {
        $event = new WorkerProcessStopped(12345, 1, 'database', 'default', 0, 100);

        // Should be able to access all properties directly
        $this->assertIsInt($event->pid);
        $this->assertIsInt($event->workerIndex);
        $this->assertIsString($event->connectionName);
        $this->assertIsString($event->queue);
        $this->assertIsInt($event->exitStatus);
        $this->assertIsInt($event->jobsProcessed);
        $this->assertIsFloat($event->timestamp);
    }

    public function testEventWithDifferentConnections()
    {
        $event1 = new WorkerProcessStopped(12345, 1, 'database', 'default');
        $event2 = new WorkerProcessStopped(12346, 2, 'redis', 'high-priority');
        $event3 = new WorkerProcessStopped(12347, 3, 'sqs', 'emails');

        $this->assertEquals('database', $event1->connectionName);
        $this->assertEquals('redis', $event2->connectionName);
        $this->assertEquals('sqs', $event3->connectionName);
    }
}