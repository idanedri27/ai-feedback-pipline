<?php
declare(strict_types=1);

namespace App\Http;

use App\Support\Logger;

/**
 * Wraps routing in a single error boundary: HttpExceptions become their JSON
 * status response; any other Throwable becomes a clean 500 (no stack trace leaked).
 */
final class Kernel
{
    /**
     * @param Router $router resolves a request to a handler
     * @param Logger $logger records unhandled exceptions before returning 500
     */
    public function __construct(
        private readonly Router $router,
        private readonly Logger $logger,
    ) {
    }

    /** Handle a request, guaranteeing a Response even on failure. */
    public function handle(Request $request): Response
    {
        try {
            return $this->router->dispatch($request);
        } catch (HttpException $e) {
            return Response::json(['error' => $e->getMessage()], $e->status);
        } catch (\Throwable $e) {
            $this->logger->error('unhandled_exception', ['exception' => $e->getMessage()]);
            return Response::json(['error' => 'internal_error'], 500);
        }
    }
}
