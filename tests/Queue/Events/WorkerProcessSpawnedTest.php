<?php

namespace Illuminate\Tests\Queue\Events;

use Illuminate\Queue\Events\WorkerProcessSpawned;
use PHPUnit\Framework\TestCase;

class WorkerProcessSpawnedTest extends TestCase
{
    public function testCanCreateWorkerProcessSpawnedEvent()
    {
        $pid = 12345;
        $workerIndex = 2;
        $connectionName = 'database';
        $queue = 'default';

        $event = new WorkerProcessSpawned($pid, $workerIndex, $connectionName, $queue);

        $this->assertEquals($pid, $event->pid);
        $this->assertEquals($workerIndex, $event->workerIndex);
        $this->assertEquals($connectionName, $event->connectionName);
        $this->assertEquals($queue, $event->queue);
        $this->assertIsFloat($event->timestamp);
        $this->assertGreaterThan(0, $event->timestamp);
    }

    public function testTimestampIsSetAutomatically()
    {
        $before = microtime(true);
        
        $event = new WorkerProcessSpawned(12345, 1, 'database', 'default');
        
        $after = microtime(true);

        $this->assertGreaterThanOrEqual($before, $event->timestamp);
        $this->assertLessThanOrEqual($after, $event->timestamp);
    }

    public function testEventWithDifferentQueues()
    {
        $event1 = new WorkerProcessSpawned(12345, 1, 'database', 'emails');
        $event2 = new WorkerProcessSpawned(12346, 2, 'redis', 'notifications');

        $this->assertEquals('emails', $event1->queue);
        $this->assertEquals('notifications', $event2->queue);
        $this->assertEquals('database', $event1->connectionName);
        $this->assertEquals('redis', $event2->connectionName);
    }

    public function testEventWithDifferentWorkerIndexes()
    {
        $event1 = new WorkerProcessSpawned(12345, 0, 'database', 'default');
        $event2 = new WorkerProcessSpawned(12346, 1, 'database', 'default');
        $event3 = new WorkerProcessSpawned(12347, 15, 'database', 'default');

        $this->assertEquals(0, $event1->workerIndex);
        $this->assertEquals(1, $event2->workerIndex);
        $this->assertEquals(15, $event3->workerIndex);
    }

    public function testEventPropertiesArePublic()
    {
        $event = new WorkerProcessSpawned(12345, 1, 'database', 'default');

        // Should be able to access all properties directly
        $this->assertIsInt($event->pid);
        $this->assertIsInt($event->workerIndex);
        $this->assertIsString($event->connectionName);
        $this->assertIsString($event->queue);
        $this->assertIsFloat($event->timestamp);
    }
}