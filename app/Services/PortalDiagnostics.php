<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class PortalDiagnostics
{
    /** @var array<string, list<int>> */
    private array $commandStartTimes = [];

    /** @var array<int, int> */
    private array $queueJobStartTimes = [];

    private const CONTEXT_KEYS = [
        'facility',
        'method',
        'http_status',
        'duration_ms',
        'exit_code',
        'exception_type',
        'exception_code',
        'stage',
        'source',
        'processed_windows',
        'saved_windows',
        'retry_count',
        'retry_scheduled',
        'symbol',
        'result',
    ];

    public function record(string $event, array $context = []): void
    {
        if (! preg_match('/\A[a-z][a-z0-9_.-]{0,79}\z/', $event)) {
            throw new InvalidArgumentException('Diagnostic event names must be lowercase identifiers.');
        }

        $context = Arr::only($context, self::CONTEXT_KEYS);
        foreach ($context as $key => $value) {
            if (is_string($value)) {
                $context[$key] = mb_substr($value, 0, 120);
            }
        }

        if (isset($context['symbol'])) {
            $context['symbol'] = mb_substr(preg_replace('/[^A-Za-z0-9._-]/', '', $context['symbol']) ?? '', 0, 24);
        }

        Log::channel('portal_diagnostics')->info($event, $context);
    }

    public function commandStarting(CommandStarting $event): void
    {
        $command = $this->commandName($event->command);
        $this->commandStartTimes[$command][] = hrtime(true);
    }

    public function commandFinished(CommandFinished $event): void
    {
        $command = $this->commandName($event->command);

        if (! isset($this->commandStartTimes[$command]) || $this->commandStartTimes[$command] === []) {
            return;
        }

        $startedAt = array_pop($this->commandStartTimes[$command]);
        if ($this->commandStartTimes[$command] === []) {
            unset($this->commandStartTimes[$command]);
        }

        $duration = (int) round((hrtime(true) - $startedAt) / 1_000_000);
        if ($event->exitCode !== 0 || $duration >= (int) config('diagnostics.slow_request_ms', 3000)) {
            $this->record('artisan_command_issue', [
                'facility' => $command,
                'method' => 'CLI',
                'duration_ms' => $duration,
                'exit_code' => $event->exitCode,
                'result' => $event->exitCode !== 0 ? 'failed' : 'slow',
            ]);
        }
    }

    public function queueJobStarting(JobProcessing $event): void
    {
        $this->queueJobStartTimes[spl_object_id($event->job)] = hrtime(true);
    }

    public function queueJobFinished(JobProcessed $event): void
    {
        $duration = $this->finishQueueJob($event->job);

        if ($duration === null || $duration < (int) config('diagnostics.slow_request_ms', 3000)) {
            return;
        }

        $this->record('queue_job_issue', [
            'facility' => $this->queueJobName($event->job),
            'method' => 'QUEUE',
            'duration_ms' => $duration,
            'result' => 'slow',
        ]);
    }

    public function queueJobFailed(JobExceptionOccurred $event): void
    {
        $duration = $this->finishQueueJob($event->job);
        $context = [
            'facility' => $this->queueJobName($event->job),
            'method' => 'QUEUE',
            'exception_type' => class_basename($event->exception),
            'exception_code' => is_numeric($event->exception->getCode()) ? (int) $event->exception->getCode() : null,
            'result' => 'failed',
        ];

        if ($duration !== null) {
            $context['duration_ms'] = $duration;
        }

        $this->record('queue_job_issue', $context);
    }

    public function logPathFor(CarbonInterface $date): string
    {
        $path = (string) config('logging.channels.portal_diagnostics.path');
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $filename = pathinfo($path, PATHINFO_FILENAME).'-'.$date->format('Y-m-d');

        if ($extension !== '') {
            $filename .= '.'.$extension;
        }

        return dirname($path).DIRECTORY_SEPARATOR.$filename;
    }

    private function commandName(string $command): string
    {
        $name = preg_replace('/[^A-Za-z0-9:_.-]/', '', $command) ?? '';

        return mb_substr($name !== '' ? $name : 'artisan', 0, 120);
    }

    private function finishQueueJob(Job $job): ?int
    {
        $startedAt = $this->queueJobStartTimes[spl_object_id($job)] ?? null;
        unset($this->queueJobStartTimes[spl_object_id($job)]);

        return $startedAt === null ? null : (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }

    private function queueJobName(Job $job): string
    {
        $name = preg_replace('/[^A-Za-z0-9_\\\\.-]/', '', class_basename($job->resolveQueuedJobClass())) ?? '';

        return mb_substr($name !== '' ? $name : 'queue', 0, 120);
    }
}
