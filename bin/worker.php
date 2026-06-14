<?php
declare(strict_types=1);

use App\Bootstrap;
use App\Support\Config;
use App\Support\Logger;
use App\Queue\RedisQueue;
use App\Worker\Worker;

require dirname(__DIR__) . '/vendor/autoload.php';

if (file_exists(dirname(__DIR__) . '/.env')) {
    Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
}

$container = Bootstrap::container();
$config = $container->get(Config::class);
$logger = $container->get(Logger::class);
$worker = $container->get(Worker::class);
$queue = $container->get(RedisQueue::class);

$reserveTimeout = $config->int('RESERVE_TIMEOUT', 5);
$visibility = $config->int('VISIBILITY_TIMEOUT', 180);
$maxJobs = $config->int('WORKER_MAX_JOBS', 200);

// Graceful shutdown: finish the in-flight job, then exit the loop.
$running = true;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stop = function (int $signo) use (&$running, $logger): void {
        $logger->info('worker_signal', ['signal' => $signo]);
        $running = false;
    };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

$logger->info('worker_started', ['reserve_timeout' => $reserveTimeout]);
$jobsHandled = 0;

while ($running) {
    // Reaper tick on every idle cycle keeps stuck jobs moving without a 2nd process.
    $worker->reap($visibility);

    $taskId = $queue->reserve($reserveTimeout);
    if ($taskId === null) {
        continue; // timeout: loop, re-check signals + reaper
    }

    try {
        $worker->processOne($taskId);
    } catch (\Throwable $e) {
        // Unexpected (non-AI) error: leave it in processing; the reaper will requeue.
        $logger->error('worker_unexpected_error', ['task_id' => $taskId, 'error' => $e->getMessage()]);
    }

    // Bound memory growth in a long-lived PHP process: exit cleanly and let the
    // container restart policy bring a fresh worker back up.
    if (++$jobsHandled >= $maxJobs) {
        $logger->info('worker_recycle', ['jobs' => $jobsHandled]);
        break;
    }
}

$logger->info('worker_stopped', ['jobs' => $jobsHandled]);
