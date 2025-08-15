<?php

namespace Illuminate\Tests\Queue;

use Illuminate\Queue\WorkerMonitor;
use PHPUnit\Framework\TestCase;

class WorkerMonitorTest extends TestCase
{
    private WorkerMonitor $monitor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monitor = new WorkerMonitor(128, 80.0);
    }

    public function testCanCreateWorkerMonitorWithDefaults()
    {
        $monitor = new WorkerMonitor();
        
        // Test by checking thresholds via health check
        $this->assertInstanceOf(WorkerMonitor::class, $monitor);
    }

    public function testCanCreateWorkerMonitorWithCustomThresholds()
    {
        $monitor = new WorkerMonitor(256, 90.0);
        
        $this->assertInstanceOf(WorkerMonitor::class, $monitor);
    }

    public function testCheckWorkerHealthWithHealthyWorkers()
    {
        $workers = [
            0 => [
                'pid' => 12345,
                'started_at' => microtime(true) - 100, // 100 seconds ago
                'jobs_processed' => 10,
            ],
        ];

        // Create a fresh monitor instance with default thresholds and mock protected methods
        $monitor = $this->getMockBuilder(WorkerMonitor::class)
            ->setConstructorArgs([128, 80.0]) // Explicitly set thresholds
            ->onlyMethods(['isProcessRunning', 'getProcessMemoryUsage', 'isZombieProcess'])
            ->getMock();

        $monitor->method('isProcessRunning')->willReturn(true);
        $monitor->method('getProcessMemoryUsage')->willReturn(64); // Under threshold (should be under default 128MB)
        $monitor->method('isZombieProcess')->willReturn(false);

        $unhealthyWorkers = $monitor->checkWorkerHealth($workers);

        $this->assertEmpty($unhealthyWorkers);
    }

    public function testCheckWorkerHealthWithUnhealthyWorkers()
    {
        $workers = [
            0 => [
                'pid' => 12345,
                'started_at' => microtime(true) - 100,
                'jobs_processed' => 10,
            ],
        ];

        // Create a monitor with explicit thresholds and mock protected methods to simulate unhealthy worker
        $monitor = $this->getMockBuilder(WorkerMonitor::class)
            ->setConstructorArgs([128, 80.0]) // Explicitly set thresholds
            ->onlyMethods(['isProcessRunning', 'getProcessMemoryUsage', 'isZombieProcess'])
            ->getMock();

        $monitor->method('isProcessRunning')->willReturn(true);
        $monitor->method('getProcessMemoryUsage')->willReturn(256); // Over threshold
        $monitor->method('isZombieProcess')->willReturn(false);

        $unhealthyWorkers = $monitor->checkWorkerHealth($workers);

        $this->assertCount(1, $unhealthyWorkers);
        $this->assertEquals(0, $unhealthyWorkers[0]['index']);
        $this->assertStringContainsString('Memory usage exceeded', $unhealthyWorkers[0]['reasons'][0]);
    }

    public function testCheckWorkerHealthWithDeadProcess()
    {
        $workers = [
            0 => [
                'pid' => 12345,
                'started_at' => microtime(true) - 100,
                'jobs_processed' => 10,
            ],
        ];

        // Create a monitor with explicit thresholds and mock protected methods to simulate dead process
        $monitor = $this->getMockBuilder(WorkerMonitor::class)
            ->setConstructorArgs([128, 80.0]) // Explicitly set thresholds
            ->onlyMethods(['isProcessRunning', 'getProcessMemoryUsage', 'isZombieProcess'])
            ->getMock();

        $monitor->method('isProcessRunning')->willReturn(false);
        $monitor->method('getProcessMemoryUsage')->willReturn(64);
        $monitor->method('isZombieProcess')->willReturn(false);

        $unhealthyWorkers = $monitor->checkWorkerHealth($workers);

        $this->assertCount(1, $unhealthyWorkers);
        $this->assertContains('Process not running', $unhealthyWorkers[0]['reasons']);
    }

    public function testCheckWorkerHealthWithZombieProcess()
    {
        $workers = [
            0 => [
                'pid' => 12345,
                'started_at' => microtime(true) - 100,
                'jobs_processed' => 10,
            ],
        ];

        // Mock the protected methods to simulate zombie process
        $monitor = $this->createPartialMock(WorkerMonitor::class, [
            'isProcessRunning',
            'getProcessMemoryUsage',
            'isZombieProcess'
        ]);

        $monitor->method('isProcessRunning')->willReturn(true);
        $monitor->method('getProcessMemoryUsage')->willReturn(64);
        $monitor->method('isZombieProcess')->willReturn(true);

        $unhealthyWorkers = $monitor->checkWorkerHealth($workers);

        $this->assertCount(1, $unhealthyWorkers);
        $this->assertContains('Process is in zombie state', $unhealthyWorkers[0]['reasons']);
    }

    public function testCheckWorkerHealthWithLongRunningProcess()
    {
        $workers = [
            0 => [
                'pid' => 12345,
                'started_at' => microtime(true) - 4000, // 4000 seconds ago (over 1 hour)
                'jobs_processed' => 10,
            ],
        ];

        // Create a monitor with explicit thresholds and mock protected methods to simulate healthy but long-running worker
        $monitor = $this->getMockBuilder(WorkerMonitor::class)
            ->setConstructorArgs([128, 80.0]) // Explicitly set thresholds
            ->onlyMethods(['isProcessRunning', 'getProcessMemoryUsage', 'isZombieProcess'])
            ->getMock();

        $monitor->method('isProcessRunning')->willReturn(true);
        $monitor->method('getProcessMemoryUsage')->willReturn(64); // Under memory threshold
        $monitor->method('isZombieProcess')->willReturn(false);

        $unhealthyWorkers = $monitor->checkWorkerHealth($workers);

        $this->assertCount(1, $unhealthyWorkers);
        $this->assertStringContainsString('Uptime exceeded', $unhealthyWorkers[0]['reasons'][0]);
    }

    public function testGetStatisticsWithEmptyWorkers()
    {
        $statistics = $this->monitor->getStatistics();

        $this->assertArrayHasKey('workers', $statistics);
        $this->assertArrayHasKey('summary', $statistics);
        $this->assertEmpty($statistics['workers']);
        $this->assertEquals(0, $statistics['summary']['total_workers']);
    }

    public function testGetStatisticsWithWorkers()
    {
        $workers = [
            0 => [
                'pid' => 12345,
                'started_at' => microtime(true) - 100,
                'jobs_processed' => 10,
            ],
            1 => [
                'pid' => 12346,
                'started_at' => microtime(true) - 200,
                'jobs_processed' => 20,
            ],
        ];

        // Create a monitor with explicit thresholds and mock protected methods
        $monitor = $this->getMockBuilder(WorkerMonitor::class)
            ->setConstructorArgs([128, 80.0]) // Explicitly set thresholds
            ->onlyMethods(['isProcessRunning', 'getProcessMemoryUsage', 'isZombieProcess'])
            ->getMock();

        $monitor->method('isProcessRunning')->willReturn(true);
        $monitor->method('getProcessMemoryUsage')->willReturn(64);
        $monitor->method('isZombieProcess')->willReturn(false);

        $monitor->checkWorkerHealth($workers);
        $statistics = $monitor->getStatistics();

        $this->assertCount(2, $statistics['workers']);
        $this->assertEquals(2, $statistics['summary']['total_workers']);
        $this->assertEquals(2, $statistics['summary']['healthy_workers']);
        $this->assertEquals(0, $statistics['summary']['unhealthy_workers']);
        $this->assertEquals(30, $statistics['summary']['total_jobs_processed']);
    }

    public function testGenerateHealthReport()
    {
        $report = $this->monitor->generateHealthReport();

        $this->assertArrayHasKey('timestamp', $report);
        $this->assertArrayHasKey('statistics', $report);
        $this->assertArrayHasKey('thresholds', $report);
        $this->assertArrayHasKey('memory', $report['thresholds']);
        $this->assertArrayHasKey('cpu', $report['thresholds']);
    }

    public function testSetMemoryThreshold()
    {
        $this->monitor->setMemoryThreshold(512);
        
        // Test by creating a worker that would be unhealthy with old threshold
        $workers = [
            0 => [
                'pid' => 12345,
                'started_at' => microtime(true) - 100,
                'jobs_processed' => 10,
            ],
        ];

        $monitor = $this->createPartialMock(WorkerMonitor::class, [
            'isProcessRunning',
            'getProcessMemoryUsage',
            'isZombieProcess'
        ]);

        $monitor->method('isProcessRunning')->willReturn(true);
        $monitor->method('getProcessMemoryUsage')->willReturn(256); // Would be unhealthy with 128MB threshold
        $monitor->method('isZombieProcess')->willReturn(false);

        $monitor->setMemoryThreshold(512);
        $unhealthyWorkers = $monitor->checkWorkerHealth($workers);

        $this->assertEmpty($unhealthyWorkers);
    }

    public function testSetCpuThreshold()
    {
        $this->monitor->setCpuThreshold(95.0);
        
        // Just test that it doesn't throw an exception
        $this->assertInstanceOf(WorkerMonitor::class, $this->monitor);
    }

    public function testReset()
    {
        $workers = [
            0 => [
                'pid' => 12345,
                'started_at' => microtime(true) - 100,
                'jobs_processed' => 10,
            ],
        ];

        // Mock and check workers to populate statistics
        $monitor = $this->createPartialMock(WorkerMonitor::class, [
            'isProcessRunning',
            'getProcessMemoryUsage',
            'isZombieProcess'
        ]);

        $monitor->method('isProcessRunning')->willReturn(true);
        $monitor->method('getProcessMemoryUsage')->willReturn(64);
        $monitor->method('isZombieProcess')->willReturn(false);

        $monitor->checkWorkerHealth($workers);
        $statistics = $monitor->getStatistics();
        $this->assertNotEmpty($statistics['workers']);

        $monitor->reset();
        $statisticsAfterReset = $monitor->getStatistics();
        $this->assertEmpty($statisticsAfterReset['workers']);
    }
}