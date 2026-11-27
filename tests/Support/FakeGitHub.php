<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A Guzzle client answering from a queue of responses and recording every request it receives.
 */
final class FakeGitHub
{
    public readonly Client $client;

    /** @var list<array{request: RequestInterface, options: array<string, mixed>}> */
    private array $history = [];

    public function __construct(ResponseInterface|\Throwable|\Closure ...$answers)
    {
        $stack = HandlerStack::create(new MockHandler(array_values($answers)));
        $stack->push(Middleware::history($this->history));
        $this->client = new Client(['handler' => $stack]);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public static function json(mixed $body, int $status = 200, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * Returns an answer that fails to connect, raised from the request really sent, as Guzzle does.
     */
    public static function connectionFailure(): \Closure
    {
        return static fn (RequestInterface $request): ConnectException => new ConnectException(
            'cURL error 28: Operation timed out after 15000 milliseconds for ' . $request->getUri(),
            $request,
        );
    }

    public function requestCount(): int
    {
        return count($this->history);
    }

    public function request(int $index = 0): RequestInterface
    {
        return $this->history[$index]['request'];
    }

    /**
     * Returns the Guzzle options a recorded request was sent with.
     *
     * @return array<string, mixed>
     */
    public function options(int $index = 0): array
    {
        return $this->history[$index]['options'];
    }

    /**
     * Returns the decoded JSON body of a recorded request.
     */
    public function sentJson(int $index = 0): mixed
    {
        return json_decode((string) $this->request($index)->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Keeps the recorded requests, Authorization headers included, out of the traces a test inspects.
     *
     * @return array<string, int>
     */
    public function __debugInfo(): array
    {
        return ['requests' => $this->requestCount()];
    }
}
