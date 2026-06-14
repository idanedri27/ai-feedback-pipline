<?php
declare(strict_types=1);

namespace App;

use App\Ai\OllamaClient;
use App\Ai\PromptBuilder;
use App\Ai\Schema;
use App\Domain\FeedbackAnalyzer;
use App\Http\Controllers\CreateFeedbackController;
use App\Http\Controllers\GetFeedbackController;
use App\Http\Kernel;
use App\Http\Router;
use App\Idempotency\IdempotencyStore;
use App\Persistence\Pdo\PdoConnection;
use App\Persistence\PostgresTaskRepository;
use App\Queue\RedisQueue;
use App\Support\Config;
use App\Support\Container;
use App\Support\Logger;
use Predis\Client as Redis;

/**
 * Composition root. Builds and populates the DI container with every service,
 * wiring concrete adapters to their ports. Shared by both entry points.
 */
final class Bootstrap
{
    /** Build a fully-wired container from environment configuration. */
    public static function container(): Container
    {
        $c = new Container();

        $c->set(Config::class, fn () => Config::fromEnv());
        $c->set(Logger::class, fn () => new Logger());

        $c->set(Redis::class, function (Container $c): Redis {
            $cfg = $c->get(Config::class);
            return new Redis([
                'scheme' => 'tcp',
                'host' => $cfg->string('REDIS_HOST', 'redis'),
                'port' => $cfg->int('REDIS_PORT', 6379),
            ]);
        });

        $c->set(PdoConnection::class, function (Container $c): PdoConnection {
            $cfg = $c->get(Config::class);
            $dsn = sprintf(
                'pgsql:host=%s;port=%d;dbname=%s',
                $cfg->string('DB_HOST', 'postgres'),
                $cfg->int('DB_PORT', 5432),
                $cfg->string('DB_NAME', 'feedback')
            );
            return new PdoConnection($dsn, $cfg->string('DB_USER', 'feedback'), $cfg->string('DB_PASSWORD', 'feedback'));
        });

        $c->set(PostgresTaskRepository::class, fn (Container $c) => new PostgresTaskRepository($c->get(PdoConnection::class)));

        $c->set(RedisQueue::class, function (Container $c): RedisQueue {
            $cfg = $c->get(Config::class);
            return new RedisQueue($c->get(Redis::class), $cfg->string('QUEUE_KEY', 'feedback:queue'), $cfg->string('PROCESSING_KEY', 'feedback:processing'));
        });

        $c->set(IdempotencyStore::class, function (Container $c): IdempotencyStore {
            $cfg = $c->get(Config::class);
            return new IdempotencyStore($c->get(Redis::class), $cfg->int('IDEMPOTENCY_TTL', 86400));
        });

        $c->set(Schema::class, fn () => new Schema());
        $c->set(PromptBuilder::class, fn () => new PromptBuilder());

        $c->set(OllamaClient::class, function (Container $c): OllamaClient {
            $cfg = $c->get(Config::class);
            return new OllamaClient(
                $cfg->string('OLLAMA_HOST', 'http://ollama:11434'),
                $cfg->string('OLLAMA_MODEL', 'llama3.1:8b'),
                $cfg->int('OLLAMA_TIMEOUT', 120),
                $cfg->int('AI_MAX_RETRIES', 2),
                $c->get(Schema::class),
                $c->get(PromptBuilder::class),
                $c->get(Logger::class),
            );
        });

        $c->set(FeedbackAnalyzer::class, fn (Container $c) => new FeedbackAnalyzer($c->get(OllamaClient::class), $c->get(Schema::class)));

        $c->set(CreateFeedbackController::class, fn (Container $c) => new CreateFeedbackController(
            $c->get(PostgresTaskRepository::class),
            $c->get(RedisQueue::class),
            $c->get(IdempotencyStore::class),
            $c->get(Config::class),
        ));
        $c->set(GetFeedbackController::class, fn (Container $c) => new GetFeedbackController($c->get(PostgresTaskRepository::class)));

        $c->set(Router::class, function (Container $c): Router {
            $router = new Router();
            $router->add('POST', '/api/v1/feedback', fn ($req, $p) => $c->get(CreateFeedbackController::class)->handle($req, $p));
            $router->add('GET', '/api/v1/feedback/{task_id}', fn ($req, $p) => $c->get(GetFeedbackController::class)->handle($req, $p));
            return $router;
        });

        $c->set(Kernel::class, fn (Container $c) => new Kernel($c->get(Router::class), $c->get(Logger::class)));

        $c->set(\App\Worker\Worker::class, function (Container $c): \App\Worker\Worker {
            $cfg = $c->get(Config::class);
            return new \App\Worker\Worker(
                $c->get(RedisQueue::class),
                $c->get(PostgresTaskRepository::class),
                $c->get(FeedbackAnalyzer::class),
                $c->get(Logger::class),
                $cfg->int('MAX_ATTEMPTS', 3),
            );
        });

        return $c;
    }
}
