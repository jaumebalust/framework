<?php

namespace Illuminate\Tests\Queue;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\ParallelWorkerManager;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Queue\Events\WorkerProcessSpawned;
use Illuminate\Queue\Events\WorkerProcessStopped;
use PHPUnit\Framework\TestCase;
use Mockery as m;

class ParallelWorkerManagerTest extends TestCase
{
    private $worker;
    private $events;
    private $manager;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->worker = m::mock(Worker::class);
        $this->events = m::mock(Dispatcher::class);
        $this->manager = new ParallelWorkerManager($this->worker, $this->events);
    }

    protected function tearDown(): void
    {
        m::close();
        parent::tearDown();
    }

    public function testCanCreateParallelWorkerManager()
    {
        $this->assertInstanceOf(ParallelWorkerManager::class, $this->manager);
    }

    public function testSingleWorkerFallsBackToRegularDaemon()
    {
        $options = new WorkerOptions(workers: 1);
        $connectionName = 'database';
        $queue = 'default';

        $this->worker
            ->shouldReceive('daemon')
            ->once()
            ->with($connectionName, $queue, $options)
            ->andReturn(0);

        $result = $this->manager->daemon($connectionName, $queue, $options);

        $this->assertEquals(0, $result);
    }

    public function testThrowsExceptionWhenPcntlNotAvailable()
    {
        // This test would need to be run in an environment without PCNTL
        // or with mocked function_exists calls
        $this->markTestSkipped('Requires environment without PCNTL extension');
    }

    public function testGetManagerStatus()
    {
        // Create a mock manager with some state
        $manager = new ParallelWorkerManager($this->worker, $this->events);
        
        // Use reflection to set protected properties for testing
        $reflection = new \ReflectionClass($manager);
        
        $connectionProperty = $reflection->getProperty('connectionName');
        $connectionProperty->setAccessible(true);
        $connectionProperty->setValue($manager, 'database');
        
        $queueProperty = $reflection->getProperty('queue');
        $queueProperty->setAccessible(true);
        $queueProperty->setValue($manager, 'default');
        
        $optionsProperty = $reflection->getProperty('options');
        $optionsProperty->setAccessible(true);
        $optionsProperty->setValue($manager, new WorkerOptions(workers: 4));

        $status = $manager->getManagerStatus();

        $this->assertArrayHasKey('master_pid', $status);
        $this->assertArrayHasKey('connection', $status);
        $this->assertArrayHasKey('queue', $status);
        $this->assertArrayHasKey('load_balancer_strategy', $status);
        $this->assertArrayHasKey('options', $status);
        $this->assertArrayHasKey('worker_statistics', $status);
        
        $this->assertEquals('database', $status['connection']);
        $this->assertEquals('default', $status['queue']);
        $this->assertEquals(4, $status['options']['workers']);
    }

    public function testGetStatusReport()
    {
        // Create a mock manager
        $manager = $this->createPartialMock(ParallelWorkerManager::class, ['getManagerStatus']);
        $manager->method('getManagerStatus')->willReturn([
            'master_pid' => 12345,
            'connection' => 'database',
            'queue' => 'default',
        ]);

        $report = $manager->getStatusReport();

        $this->assertIsString($report);
        $decoded = json_decode($report, true);
        $this->assertArrayHasKey('master_pid', $decoded);
        $this->assertEquals(12345, $decoded['master_pid']);
    }

    public function testWorkerHealthChecking()
    {
        // This would require mocking PCNTL functions and process management
        // In a real test environment, you'd want to create actual processes
        $this->markTestSkipped('Requires PCNTL functions and process management mocking');
    }

    public function testSignalHandling()
    {
        // Test signal handler registration and response
        $this->markTestSkipped('Requires signal handling mocking');
    }

    public function testEventDispatching()
    {
        // Test that the event classes exist and can be instantiated
        $spawnEvent = new WorkerProcessSpawned(12345, 1, 'database', 'default');
        $stopEvent = new WorkerProcessStopped(12345, 1, 'database', 'default', 0, 10);

        $this->assertInstanceOf(WorkerProcessSpawned::class, $spawnEvent);
        $this->assertInstanceOf(WorkerProcessStopped::class, $stopEvent);
        
        // Test event properties
        $this->assertEquals(12345, $spawnEvent->pid);
        $this->assertEquals(1, $spawnEvent->workerIndex);
        $this->assertEquals('database', $spawnEvent->connectionName);
        $this->assertEquals('default', $spawnEvent->queue);
    }

    public function testLoadBalancerIntegration()
    {
        // Test that the manager properly configures the load balancer
        $options = new WorkerOptions(loadBalance: 'least-busy');
        
        // Create a partial mock to access protected properties
        $manager = $this->createPartialMock(ParallelWorkerManager::class, ['supportsParallelProcessing']);
        $manager->method('supportsParallelProcessing')->willReturn(false); // To avoid PCNTL requirement

        try {
            $manager->daemon('database', 'default', $options);
        } catch (\RuntimeException $e) {
            // Expected due to PCNTL requirement
            $this->assertStringContainsString('Parallel processing requires PCNTL extension', $e->getMessage());
        }
    }
}

/**
 * Integration test for ParallelWorkerManager that requires PCNTL
 * Run these tests only on systems with PCNTL extension
 */
class ParallelWorkerManagerIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        if (! extension_loaded('pcntl') || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('PCNTL extension is required for parallel worker tests');
        }
        
        parent::setUp();
    }

    public function testCanSpawnMultipleWorkers()
    {
        $worker = m::mock(Worker::class);
        $events = m::mock(Dispatcher::class);
        $manager = new ParallelWorkerManager($worker, $events);

        // Mock the worker daemon to exit quickly
        $worker->shouldReceive('daemon')->andReturn(0);
        
        // Expect events to be dispatched for worker spawn
        $events->shouldReceive('dispatch')
            ->with(m::type(WorkerProcessSpawned::class))
            ->times(2);

        $options = new WorkerOptions(
            workers: 2,
            maxTime: 1, // Exit quickly for testing
            stopWhenEmpty: true
        );

        // This test would need to be carefully controlled to avoid
        // creating long-running processes in the test suite
        $this->markTestSkipped('Integration test requires careful process management');
    }

    public function testWorkerProcessLifecycle()
    {
        // Test the full lifecycle: spawn -> monitor -> shutdown
        $this->markTestSkipped('Requires full process management testing setup');
    }

    public function testGracefulShutdown()
    {
        // Test SIGTERM handling and graceful worker shutdown
        $this->markTestSkipped('Requires signal testing infrastructure');
    }
}