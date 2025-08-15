<?php

namespace Illuminate\Tests\Queue\Console;

use Illuminate\Queue\Console\WorkerStatusCommand;
use Illuminate\Queue\WorkerMonitor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class WorkerStatusCommandTest extends TestCase
{
    private WorkerStatusCommand $command;

    protected function setUp(): void
    {
        parent::setUp();
        $this->command = new WorkerStatusCommand();
    }

    public function testCommandName()
    {
        $this->assertEquals('queue:worker-status', $this->command->getName());
    }

    public function testCommandDescription()
    {
        $this->assertEquals('Display the status of queue workers', $this->command->getDescription());
    }

    public function testCommandSignature()
    {
        $definition = $this->command->getDefinition();

        $this->assertTrue($definition->hasOption('json'));
        $this->assertTrue($definition->hasOption('watch'));
        $this->assertTrue($definition->hasOption('interval'));

        $this->assertEquals('5', $definition->getOption('interval')->getDefault());
    }

    public function testDisplayWorkerStatusWithoutJson()
    {
        // Mock the command to override protected methods and option calls
        $command = $this->createPartialMock(WorkerStatusCommand::class, ['displayStatusTable', 'option']);
        $command->method('option')->with('json')->willReturn(false);
        $command->expects($this->once())->method('displayStatusTable');

        $reflection = new \ReflectionClass($command);
        $method = $reflection->getMethod('displayWorkerStatus');
        $method->setAccessible(true);

        $monitor = $this->createMock(WorkerMonitor::class);
        $monitor->method('getStatistics')->willReturn([
            'workers' => [],
            'summary' => [
                'total_workers' => 0,
                'healthy_workers' => 0,
                'unhealthy_workers' => 0,
                'total_jobs_processed' => 0,
                'average_memory_usage' => 0,
                'average_uptime' => 0,
            ],
        ]);

        $result = $method->invoke($command, $monitor);

        $this->assertEquals(0, $result);
    }

    public function testDisplayWorkerStatusWithJson()
    {
        $command = $this->createPartialMock(WorkerStatusCommand::class, ['option', 'line']);
        $command->method('option')->willReturnMap([
            ['json', true],
        ]);

        $statistics = [
            'workers' => [],
            'summary' => [
                'total_workers' => 2,
                'healthy_workers' => 2,
                'unhealthy_workers' => 0,
                'total_jobs_processed' => 150,
                'average_memory_usage' => 64.5,
                'average_uptime' => 3600,
            ],
        ];

        $command->expects($this->once())
            ->method('line')
            ->with(json_encode($statistics, JSON_PRETTY_PRINT));

        $reflection = new \ReflectionClass($command);
        $method = $reflection->getMethod('displayWorkerStatus');
        $method->setAccessible(true);

        $monitor = $this->createMock(WorkerMonitor::class);
        $monitor->method('getStatistics')->willReturn($statistics);

        $result = $method->invoke($command, $monitor);

        $this->assertEquals(0, $result);
    }

    public function testFormatUptime()
    {
        $reflection = new \ReflectionClass($this->command);
        $method = $reflection->getMethod('formatUptime');
        $method->setAccessible(true);

        // Test seconds only
        $this->assertEquals('01:30', $method->invoke($this->command, 90));

        // Test minutes and seconds
        $this->assertEquals('05:45', $method->invoke($this->command, 345));

        // Test hours, minutes, and seconds
        $this->assertEquals('01:30:45', $method->invoke($this->command, 5445));

        // Test multiple hours
        $this->assertEquals('12:05:30', $method->invoke($this->command, 43530));

        // Test zero
        $this->assertEquals('00:00', $method->invoke($this->command, 0));

        // Test fractional seconds (should be floored)
        $this->assertEquals('00:05', $method->invoke($this->command, 5.7));
    }

    public function testDisplayStatusTableWithEmptyWorkers()
    {
        $command = $this->createPartialMock(WorkerStatusCommand::class, ['info', 'table', 'newLine', 'warn']);
        
        $statistics = [
            'workers' => [],
            'summary' => [
                'total_workers' => 0,
                'healthy_workers' => 0,
                'unhealthy_workers' => 0,
                'total_jobs_processed' => 0,
                'average_memory_usage' => 0,
                'average_uptime' => 0,
            ],
        ];

        $command->expects($this->exactly(1))->method('info');
        $command->expects($this->once())->method('table');
        $command->expects($this->once())->method('newLine');
        $command->expects($this->once())->method('warn')->with('No workers currently running.');

        $reflection = new \ReflectionClass($command);
        $method = $reflection->getMethod('displayStatusTable');
        $method->setAccessible(true);

        $method->invoke($command, $statistics);
    }

    public function testDisplayStatusTableWithWorkers()
    {
        $command = $this->createPartialMock(WorkerStatusCommand::class, ['info', 'table', 'newLine', 'formatUptime']);
        
        $now = microtime(true);
        $statistics = [
            'workers' => [
                12345 => [
                    'pid' => 12345,
                    'healthy' => true,
                    'jobs_processed' => 100,
                    'memory_usage' => 64.5,
                    'uptime' => 3600,
                    'started_at' => $now - 3600,
                ],
                12346 => [
                    'pid' => 12346,
                    'healthy' => false,
                    'jobs_processed' => 50,
                    'memory_usage' => 128.0,
                    'uptime' => 1800,
                    'started_at' => $now - 1800,
                ],
            ],
            'summary' => [
                'total_workers' => 2,
                'healthy_workers' => 1,
                'unhealthy_workers' => 1,
                'total_jobs_processed' => 150,
                'average_memory_usage' => 96.25,
                'average_uptime' => 2700,
            ],
        ];

        $command->method('formatUptime')->willReturnMap([
            [2700, '45:00'],
            [3600, '01:00:00'],
            [1800, '30:00'],
        ]);

        $command->expects($this->exactly(2))->method('info');
        $command->expects($this->exactly(2))->method('table');
        $command->expects($this->once())->method('newLine');

        $reflection = new \ReflectionClass($command);
        $method = $reflection->getMethod('displayStatusTable');
        $method->setAccessible(true);

        $method->invoke($command, $statistics);
    }

    public function testWatchModeNotTestableWithoutControllingTime()
    {
        // Watch mode uses sleep() and infinite loop, making it difficult to test
        // In a real implementation, you'd want to make the sleep interval configurable
        // and add a way to break out of the loop for testing
        $this->markTestSkipped('Watch mode requires time control for proper testing');
    }

    public function testHandleMethodReturnsCorrectly()
    {
        $command = $this->createPartialMock(WorkerStatusCommand::class, ['option', 'displayWorkerStatus']);
        $command->method('option')->willReturnMap([
            ['watch', false],
        ]);
        $command->method('displayWorkerStatus')->willReturn(0);

        $result = $command->handle();

        $this->assertEquals(0, $result);
    }

    public function testIntervalOptionValidation()
    {
        $command = $this->createPartialMock(WorkerStatusCommand::class, ['option']);
        $command->method('option')->willReturnMap([
            ['interval', '0'], // Invalid interval
        ]);

        $reflection = new \ReflectionClass($command);
        $method = $reflection->getMethod('watchWorkerStatus');
        $method->setAccessible(true);

        // The method should handle invalid intervals by defaulting to minimum of 1
        // This would require actually testing the watch method, which is complex due to the infinite loop
        $this->markTestSkipped('Requires mocking sleep and time functions for proper testing');
    }
}