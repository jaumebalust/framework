<?php

namespace Illuminate\Tests\Queue;

use Illuminate\Queue\WorkerOptions;
use PHPUnit\Framework\TestCase;

class WorkerOptionsTest extends TestCase
{
    public function testCanCreateWorkerOptionsWithDefaults()
    {
        $options = new WorkerOptions();

        $this->assertEquals('default', $options->name);
        $this->assertEquals(0, $options->backoff);
        $this->assertEquals(128, $options->memory);
        $this->assertEquals(60, $options->timeout);
        $this->assertEquals(3, $options->sleep);
        $this->assertEquals(1, $options->maxTries);
        $this->assertFalse($options->force);
        $this->assertFalse($options->stopWhenEmpty);
        $this->assertEquals(0, $options->maxJobs);
        $this->assertEquals(0, $options->maxTime);
        $this->assertEquals(0, $options->rest);
        $this->assertEquals(1, $options->workers);
        $this->assertEquals(300, $options->workerTimeout);
        $this->assertEquals(128, $options->workerMemory);
        $this->assertEquals('round-robin', $options->loadBalance);
    }

    public function testCanCreateWorkerOptionsWithCustomValues()
    {
        $options = new WorkerOptions(
            'custom-worker',
            10,
            256,
            120,
            5,
            3,
            true,
            true,
            100,
            3600,
            2,
            8,
            600,
            512,
            'least-busy'
        );

        $this->assertEquals('custom-worker', $options->name);
        $this->assertEquals(10, $options->backoff);
        $this->assertEquals(256, $options->memory);
        $this->assertEquals(120, $options->timeout);
        $this->assertEquals(5, $options->sleep);
        $this->assertEquals(3, $options->maxTries);
        $this->assertTrue($options->force);
        $this->assertTrue($options->stopWhenEmpty);
        $this->assertEquals(100, $options->maxJobs);
        $this->assertEquals(3600, $options->maxTime);
        $this->assertEquals(2, $options->rest);
        $this->assertEquals(8, $options->workers);
        $this->assertEquals(600, $options->workerTimeout);
        $this->assertEquals(512, $options->workerMemory);
        $this->assertEquals('least-busy', $options->loadBalance);
    }

    public function testParallelProcessingOptions()
    {
        $options = new WorkerOptions(
            workers: 4,
            workerTimeout: 300,
            workerMemory: 256,
            loadBalance: 'queue-based'
        );

        $this->assertEquals(4, $options->workers);
        $this->assertEquals(300, $options->workerTimeout);
        $this->assertEquals(256, $options->workerMemory);
        $this->assertEquals('queue-based', $options->loadBalance);
    }

    public function testSingleWorkerMode()
    {
        $options = new WorkerOptions(workers: 1);
        
        $this->assertEquals(1, $options->workers);
        $this->assertFalse($this->isParallelMode($options));
    }

    public function testParallelWorkerMode()
    {
        $options = new WorkerOptions(workers: 4);
        
        $this->assertEquals(4, $options->workers);
        $this->assertTrue($this->isParallelMode($options));
    }

    private function isParallelMode(WorkerOptions $options): bool
    {
        return $options->workers > 1;
    }
}