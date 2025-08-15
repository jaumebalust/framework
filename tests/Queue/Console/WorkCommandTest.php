<?php

namespace Illuminate\Tests\Queue\Console;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Foundation\Application;
use Illuminate\Queue\Console\WorkCommand;
use Illuminate\Queue\ParallelWorkerManager;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use PHPUnit\Framework\TestCase;
use Mockery as m;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class WorkCommandTest extends TestCase
{
    private $worker;
    private $cache;
    private $app;
    private $command;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->worker = m::mock(Worker::class);
        $this->cache = m::mock(Cache::class);
        $this->app = m::mock(Application::class);
        $this->command = new WorkCommand($this->worker, $this->cache);
        
        // Mock the Laravel application
        $this->command->setLaravel($this->app);
    }

    protected function tearDown(): void
    {
        m::close();
        parent::tearDown();
    }

    public function testGatherWorkerOptionsWithDefaults()
    {
        $input = new ArrayInput([]);
        $output = new BufferedOutput();
        
        // Mock the command's option method
        $command = $this->createPartialMock(WorkCommand::class, ['option']);
        $command->method('option')->willReturnMap([
            ['name', 'default'],
            ['backoff', 0],
            ['delay', 0],
            ['memory', 128],
            ['timeout', 60],
            ['sleep', 3],
            ['tries', 1],
            ['force', false],
            ['stop-when-empty', false],
            ['max-jobs', 0],
            ['max-time', 0],
            ['rest', 0],
            ['workers', 1],
            ['worker-timeout', 300],
            ['worker-memory', 128],
            ['load-balance', 'round-robin'],
        ]);

        $reflection = new \ReflectionClass($command);
        $method = $reflection->getMethod('gatherWorkerOptions');
        $method->setAccessible(true);
        
        $options = $method->invoke($command);

        $this->assertInstanceOf(WorkerOptions::class, $options);
        $this->assertEquals('default', $options->name);
        $this->assertEquals(1, $options->workers);
        $this->assertEquals(300, $options->workerTimeout);
        $this->assertEquals(128, $options->workerMemory);
        $this->assertEquals('round-robin', $options->loadBalance);
    }

    public function testGatherWorkerOptionsWithParallelSettings()
    {
        $command = $this->createPartialMock(WorkCommand::class, ['option']);
        $command->method('option')->willReturnMap([
            ['name', 'parallel-worker'],
            ['backoff', 5],
            ['delay', 0],
            ['memory', 256],
            ['timeout', 120],
            ['sleep', 2],
            ['tries', 3],
            ['force', true],
            ['stop-when-empty', false],
            ['max-jobs', 100],
            ['max-time', 3600],
            ['rest', 1],
            ['workers', 8],
            ['worker-timeout', 600],
            ['worker-memory', 512],
            ['load-balance', 'least-busy'],
        ]);

        $reflection = new \ReflectionClass($command);
        $method = $reflection->getMethod('gatherWorkerOptions');
        $method->setAccessible(true);
        
        $options = $method->invoke($command);

        $this->assertEquals('parallel-worker', $options->name);
        $this->assertEquals(8, $options->workers);
        $this->assertEquals(600, $options->workerTimeout);
        $this->assertEquals(512, $options->workerMemory);
        $this->assertEquals('least-busy', $options->loadBalance);
    }

    public function testRunWorkerWithSingleWorker()
    {
        $command = $this->createPartialMock(WorkCommand::class, ['gatherWorkerOptions', 'option']);
        $command->method('option')->willReturnMap([
            ['name', 'test-worker'],
            ['once', false],
        ]);
        $command->method('gatherWorkerOptions')->willReturn(new WorkerOptions(workers: 1));

        // Mock the worker
        $worker = m::mock(Worker::class);
        $worker->shouldReceive('setName')->with('test-worker')->andReturnSelf();
        $worker->shouldReceive('setCache')->andReturnSelf();
        $worker->shouldReceive('daemon')->once()->andReturn(0);

        // Set the worker on the command
        $reflection = new \ReflectionClass($command);
        $workerProperty = $reflection->getProperty('worker');
        $workerProperty->setAccessible(true);
        $workerProperty->setValue($command, $worker);

        $cacheProperty = $reflection->getProperty('cache');
        $cacheProperty->setAccessible(true);
        $cacheProperty->setValue($command, $this->cache);

        $method = $reflection->getMethod('runWorker');
        $method->setAccessible(true);
        
        $result = $method->invoke($command, 'database', 'default');

        $this->assertEquals(0, $result);
    }

    public function testRunWorkerWithMultipleWorkers()
    {
        $command = $this->createPartialMock(WorkCommand::class, ['gatherWorkerOptions', 'option']);
        $command->method('option')->willReturnMap([
            ['name', 'parallel-worker'],
            ['once', false],
        ]);
        $command->method('gatherWorkerOptions')->willReturn(new WorkerOptions(workers: 4));

        // Mock events for ParallelWorkerManager
        $events = m::mock('Illuminate\Contracts\Events\Dispatcher');
        $this->app->shouldReceive('offsetGet')->with('events')->andReturn($events);

        // Mock ParallelWorkerManager
        $parallelManager = m::mock(ParallelWorkerManager::class);
        $parallelManager->shouldReceive('daemon')->once()->andReturn(0);

        // Set the parallel manager on the command
        $reflection = new \ReflectionClass($command);
        $parallelProperty = $reflection->getProperty('parallelManager');
        $parallelProperty->setAccessible(true);
        $parallelProperty->setValue($command, $parallelManager);

        $method = $reflection->getMethod('runWorker');
        $method->setAccessible(true);
        
        $result = $method->invoke($command, 'database', 'default');

        $this->assertEquals(0, $result);
    }

    public function testRunWorkerWithOnceOptionUsesRegularWorker()
    {
        $command = $this->createPartialMock(WorkCommand::class, ['gatherWorkerOptions', 'option']);
        $command->method('option')->willReturnMap([
            ['name', 'once-worker'],
            ['once', true],
        ]);
        $command->method('gatherWorkerOptions')->willReturn(new WorkerOptions(workers: 4)); // Multiple workers requested

        // Even with multiple workers, should use regular worker when --once is specified
        $worker = m::mock(Worker::class);
        $worker->shouldReceive('setName')->with('once-worker')->andReturnSelf();
        $worker->shouldReceive('setCache')->andReturnSelf();
        $worker->shouldReceive('runNextJob')->once()->andReturn(0); // Should call runNextJob, not daemon

        $reflection = new \ReflectionClass($command);
        $workerProperty = $reflection->getProperty('worker');
        $workerProperty->setAccessible(true);
        $workerProperty->setValue($command, $worker);

        $cacheProperty = $reflection->getProperty('cache');
        $cacheProperty->setAccessible(true);
        $cacheProperty->setValue($command, $this->cache);

        $method = $reflection->getMethod('runWorker');
        $method->setAccessible(true);
        
        $result = $method->invoke($command, 'database', 'default');

        $this->assertEquals(0, $result);
    }

    public function testCommandSignature()
    {
        $command = new WorkCommand($this->worker, $this->cache);
        $signature = $command->getDefinition();

        // Test that new parallel options are present
        $this->assertTrue($signature->hasOption('workers'));
        $this->assertTrue($signature->hasOption('worker-timeout'));
        $this->assertTrue($signature->hasOption('worker-memory'));
        $this->assertTrue($signature->hasOption('load-balance'));

        // Test default values
        $this->assertEquals('1', $signature->getOption('workers')->getDefault());
        $this->assertEquals('300', $signature->getOption('worker-timeout')->getDefault());
        $this->assertEquals('128', $signature->getOption('worker-memory')->getDefault());
        $this->assertEquals('round-robin', $signature->getOption('load-balance')->getDefault());
    }

    public function testCommandDescription()
    {
        $command = new WorkCommand($this->worker, $this->cache);
        
        $this->assertStringContainsString('parallel workers', $command->getDescription());
    }

    public function testParallelManagerCreationWhenNotProvided()
    {
        $command = new WorkCommand($this->worker, $this->cache);
        
        // Mock Laravel app and events
        $events = m::mock('Illuminate\Contracts\Events\Dispatcher');
        $this->app->shouldReceive('offsetGet')->with('events')->andReturn($events);
        $command->setLaravel($this->app);

        $command = $this->createPartialMock(WorkCommand::class, ['gatherWorkerOptions', 'option']);
        $command->method('option')->willReturnMap([
            ['name', 'test'],
            ['once', false],
        ]);
        $command->method('gatherWorkerOptions')->willReturn(new WorkerOptions(workers: 2));
        $command->setLaravel($this->app);

        $reflection = new \ReflectionClass($command);
        $workerProperty = $reflection->getProperty('worker');
        $workerProperty->setAccessible(true);
        $workerProperty->setValue($command, $this->worker);

        $method = $reflection->getMethod('runWorker');
        $method->setAccessible(true);

        // Should create ParallelWorkerManager internally
        try {
            $method->invoke($command, 'database', 'default');
        } catch (\Exception $e) {
            // Expected to fail due to mocking, but the important thing is it creates the manager
        }

        $parallelProperty = $reflection->getProperty('parallelManager');
        $parallelProperty->setAccessible(true);
        $parallelManager = $parallelProperty->getValue($command);

        $this->assertInstanceOf(ParallelWorkerManager::class, $parallelManager);
    }
}