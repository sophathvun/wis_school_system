<?php

use App\Services\DatabaseBackupService;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

beforeEach(function () {
    config(['cache.default' => 'array', 'database.default' => 'backup_test',
        'database.connections.backup_test' => ['driver' => 'mysql', 'database' => 'test_backup', 'password' => 'test-secret'],
        'backups.timeout' => 1800]);
    $this->backupDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'school-backup-test-'.bin2hex(random_bytes(8));
    mkdir($this->backupDirectory);
});

afterEach(function () {
    foreach (glob($this->backupDirectory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($this->backupDirectory);
});

function backupServiceForTest(string $directory, Closure $factory): DatabaseBackupService
{
    return new class($directory, $factory) extends DatabaseBackupService {
        public function __construct(private string $testDirectory, private Closure $factory) {}
        public function directory(): string { return $this->testDirectory; }
        protected function dumpProcess(array $arguments, string $password, int $timeout): Process
        {
            return ($this->factory)($arguments, $password, $timeout);
        }
    };
}

it('sets the dump timeout without sending it as standard input', function () {
    $method = new ReflectionMethod(DatabaseBackupService::class, 'dumpProcess');
    $process = $method->invoke(new DatabaseBackupService, ['mysqldump', 'test_backup'], 'test-secret', 1800);
    expect($process->getTimeout())->toBe(1800.0)
        ->and($process->getInput())->toBeNull()
        ->and($process->getCommandLine())->not->toContain('test-secret');
});

it('publishes only a verified compressed dump and keeps existing backups', function () {
    file_put_contents($this->backupDirectory.'/existing.sql', 'previous backup');
    $service = backupServiceForTest($this->backupDirectory, function ($arguments, $password, $timeout) {
        expect($timeout)->toBe(1800)->and($password)->toBe('test-secret');
        $result = collect($arguments)->first(fn ($argument) => str_starts_with($argument, '--result-file='));
        $partial = substr($result, strlen('--result-file='));
        expect($partial)->toEndWith('.sql.partial');
        $process = Mockery::mock(Process::class);
        $process->shouldReceive('run')->once()->andReturnUsing(function () use ($partial) {
            expect(glob($this->backupDirectory.'/*.sql'))->toHaveCount(1);
            file_put_contents($partial, str_repeat('completed SQL dump', 1000));
            return 0;
        });
        $process->shouldReceive('isSuccessful')->once()->andReturnTrue();
        return $process;
    });
    $backup = $service->create();
    $zip = new ZipArchive;
    expect($backup['filename'])->toEndWith('.zip')->and($backup['size'])->toBeLessThan(18000)
        ->and(file_get_contents($this->backupDirectory.'/existing.sql'))->toBe('previous backup')
        ->and(glob($this->backupDirectory.'/*.partial'))->toBeEmpty()
        ->and(glob($this->backupDirectory.'/*.sql'))->toHaveCount(1);
    expect($zip->open($this->backupDirectory.'/'.$backup['filename'], ZipArchive::CHECKCONS))->toBeTrue();
    try {
        expect($zip->numFiles)->toBe(1)
            ->and($zip->getNameIndex(0))->toBe(pathinfo($backup['filename'], PATHINFO_FILENAME).'.sql')
            ->and($zip->getFromIndex(0))->toBe(str_repeat('completed SQL dump', 1000));
    } finally { $zip->close(); }
});

it('does not publish a ZIP or retain temporary dumps if compression fails', function () {
    file_put_contents($this->backupDirectory.'/existing.sql', 'previous backup');
    $service = new class($this->backupDirectory) extends DatabaseBackupService {
        public function __construct(private string $testDirectory) {}
        public function directory(): string { return $this->testDirectory; }
        protected function dumpProcess(array $arguments, string $password, int $timeout): Process {
            $partial = substr(collect($arguments)->first(fn ($argument) => str_starts_with($argument, '--result-file=')), strlen('--result-file='));
            $process = Mockery::mock(Process::class);
            $process->shouldReceive('run')->andReturnUsing(function () use ($partial) {file_put_contents($partial, 'completed dump'); return 0;});
            $process->shouldReceive('isSuccessful')->andReturnTrue();
            return $process;
        }
        protected function createArchive(string $source, string $target, string $entryName): void {
            file_put_contents($target, 'incomplete ZIP');
            throw new RuntimeException('Compression failed');
        }
    };
    expect(fn () => $service->create())->toThrow(RuntimeException::class, 'Compression failed');
    expect(glob($this->backupDirectory.'/*.zip'))->toBeEmpty()
        ->and(glob($this->backupDirectory.'/*.partial'))->toBeEmpty()
        ->and(file_get_contents($this->backupDirectory.'/existing.sql'))->toBe('previous backup');
});

it('cleans up failed or interrupted dumps without publishing them', function ($failure) {
    $service = backupServiceForTest($this->backupDirectory, function ($arguments) use ($failure) {
        $result = collect($arguments)->first(fn ($argument) => str_starts_with($argument, '--result-file='));
        $partial = substr($result, strlen('--result-file='));
        $process = Mockery::mock(Process::class);
        $process->shouldReceive('run')->once()->andReturnUsing(function () use ($partial, $failure) {
            file_put_contents($partial, $failure === 'empty' ? '' : 'incomplete');
            if ($failure === 'timeout') {
                $timedProcess = new Process(['mysqldump'], timeout: 1800);
                throw new ProcessTimedOutException($timedProcess, ProcessTimedOutException::TYPE_GENERAL);
            }
            if ($failure === 'exception') throw new RuntimeException('Process could not start');
            return 1;
        });
        if (in_array($failure, ['exit', 'empty'])) {
            $process->shouldReceive('isSuccessful')->once()->andReturn($failure === 'empty');
            $process->shouldReceive('getErrorOutput')->once()->andReturn('Dump failed');
        }
        return $process;
    });
    expect(fn () => $service->create())->toThrow(RuntimeException::class,
        $failure === 'timeout' ? '1800-second limit' : ($failure === 'exception' ? 'Process could not start' : 'Dump failed'));
    expect(glob($this->backupDirectory.'/*'))->toBeEmpty();
})->with(['exit', 'empty', 'timeout', 'exception']);
