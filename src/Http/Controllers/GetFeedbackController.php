<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Persistence\TaskRepository;

/**
 * Returns a task's processing status and, when completed, the original payload
 * plus the structured AI result.
 */
final class GetFeedbackController
{
    public function __construct(private readonly TaskRepository $tasks)
    {
    }

    /**
     * Handle GET /api/v1/feedback/{task_id}.
     * @param array<string,string> $params route params containing `task_id`
     */
    public function handle(Request $request, array $params): Response
    {
        $task = $this->tasks->find($params['task_id'] ?? '');
        if ($task === null) {
            return Response::json(['error' => 'task not found'], 404);
        }

        $payload = is_string($task['payload']) ? json_decode($task['payload'], true) : $task['payload'];
        $result = $task['result'] ?? null;
        if (is_string($result)) {
            $result = json_decode($result, true);
        }

        return Response::json([
            'task_id' => $task['id'],
            'status' => $task['status'],
            'payload' => $payload,
            'result' => $task['status'] === 'completed' ? $result : null,
        ]);
    }
}
