<?php

namespace Illuminate\Tests\Queue;

use Illuminate\Queue\LoadBalancer;
use PHPUnit\Framework\TestCase;

class LoadBalancerTest extends TestCase
{
    public function testCanCreateLoadBalancerWithDefaultStrategy()
    {
        $loadBalancer = new LoadBalancer();
        
        $this->assertEquals('round-robin', $loadBalancer->getStrategy());
    }

    public function testCanCreateLoadBalancerWithCustomStrategy()
    {
        $loadBalancer = new LoadBalancer('least-busy');
        
        $this->assertEquals('least-busy', $loadBalancer->getStrategy());
    }

    public function testCanSetStrategy()
    {
        $loadBalancer = new LoadBalancer();
        $loadBalancer->setStrategy('queue-based');
        
        $this->assertEquals('queue-based', $loadBalancer->getStrategy());
    }

    public function testRoundRobinSelection()
    {
        $loadBalancer = new LoadBalancer('round-robin');
        $workers = [0 => [], 1 => [], 2 => []];

        $selected = [];
        for ($i = 0; $i < 6; $i++) {
            $selected[] = $loadBalancer->selectWorker($workers);
        }

        // Should cycle through workers: 0, 1, 2, 0, 1, 2
        $this->assertEquals([0, 1, 2, 0, 1, 2], $selected);
    }

    public function testQueueBasedSelection()
    {
        $loadBalancer = new LoadBalancer('queue-based');
        $workers = [0 => [], 1 => [], 2 => []];

        $worker1 = $loadBalancer->selectWorker($workers, 'emails');
        $worker2 = $loadBalancer->selectWorker($workers, 'emails');
        $worker3 = $loadBalancer->selectWorker($workers, 'notifications');

        // Same queue should get same worker
        $this->assertEquals($worker1, $worker2);
        // Different queue might get different worker
        $this->assertContains($worker3, [0, 1, 2]);
    }

    public function testLeastBusySelection()
    {
        $loadBalancer = new LoadBalancer('least-busy');
        $workers = [
            0 => ['jobs_processed' => 10],
            1 => ['jobs_processed' => 5],
            2 => ['jobs_processed' => 15],
        ];

        $selected = $loadBalancer->selectWorker($workers);
        
        // Should select worker 1 (least busy with 5 jobs)
        $this->assertEquals(1, $selected);
    }

    public function testRandomSelection()
    {
        $loadBalancer = new LoadBalancer('random');
        $workers = [0 => [], 1 => [], 2 => []];

        $selected = [];
        for ($i = 0; $i < 100; $i++) {
            $selected[] = $loadBalancer->selectWorker($workers);
        }

        // Should have selected all workers at least once in 100 iterations
        $uniqueSelected = array_unique($selected);
        $this->assertCount(3, $uniqueSelected);
        $this->assertContains(0, $uniqueSelected);
        $this->assertContains(1, $uniqueSelected);
        $this->assertContains(2, $uniqueSelected);
    }

    public function testSelectWorkerWithEmptyWorkersArray()
    {
        $loadBalancer = new LoadBalancer();
        $result = $loadBalancer->selectWorker([]);
        
        $this->assertNull($result);
    }

    public function testFallbackToRoundRobinForUnknownStrategy()
    {
        $loadBalancer = new LoadBalancer('unknown-strategy');
        $workers = [0 => [], 1 => []];

        $selected1 = $loadBalancer->selectWorker($workers);
        $selected2 = $loadBalancer->selectWorker($workers);
        $selected3 = $loadBalancer->selectWorker($workers);

        // Should behave like round-robin
        $this->assertEquals([0, 1, 0], [$selected1, $selected2, $selected3]);
    }

    public function testQueueBasedSelectionWithWorkerUnavailable()
    {
        $loadBalancer = new LoadBalancer('queue-based');
        $workers = [0 => [], 1 => [], 2 => []];

        // Assign queue to a worker
        $worker1 = $loadBalancer->selectWorker($workers, 'emails');
        
        // Remove that worker
        unset($workers[$worker1]);
        
        // Should reassign to an available worker
        $worker2 = $loadBalancer->selectWorker($workers, 'emails');
        $this->assertNotEquals($worker1, $worker2);
        $this->assertContains($worker2, array_keys($workers));
    }

    public function testQueueBasedSelectionWithoutQueue()
    {
        $loadBalancer = new LoadBalancer('queue-based');
        $workers = [0 => [], 1 => []];

        $selected1 = $loadBalancer->selectWorker($workers);
        $selected2 = $loadBalancer->selectWorker($workers);

        // Should fallback to round-robin when no queue specified
        $this->assertEquals([0, 1], [$selected1, $selected2]);
    }

    public function testGetQueueAssignments()
    {
        $loadBalancer = new LoadBalancer('queue-based');
        $workers = [0 => [], 1 => []];

        $loadBalancer->selectWorker($workers, 'emails');
        $loadBalancer->selectWorker($workers, 'notifications');

        $assignments = $loadBalancer->getQueueAssignments();
        
        $this->assertArrayHasKey('emails', $assignments);
        $this->assertArrayHasKey('notifications', $assignments);
        $this->assertContains($assignments['emails'], [0, 1]);
        $this->assertContains($assignments['notifications'], [0, 1]);
    }

    public function testReset()
    {
        $loadBalancer = new LoadBalancer('queue-based');
        $workers = [0 => [], 1 => []];

        // Make some selections
        $loadBalancer->selectWorker($workers, 'emails');
        $loadBalancer->selectWorker($workers);

        $this->assertNotEmpty($loadBalancer->getQueueAssignments());

        // Reset
        $loadBalancer->reset();

        $this->assertEmpty($loadBalancer->getQueueAssignments());
    }
}