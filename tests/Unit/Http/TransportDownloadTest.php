<?php

declare(strict_types=1);

namespace Zephyrus\GitHub\Tests\Unit\Http;

use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Zephyrus\GitHub\Exception\GitHubException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\Http\Transport;
use Zephyrus\GitHub\Tests\Support\CatchesThrowables;
use Zephyrus\GitHub\Tests\Support\FakeGitHub;

final class TransportDownloadTest extends TestCase
{
    use CatchesThrowables;

    private const string TOKEN = 'ghs_installationToken456';
    private const string ZIPBALL = '/repos/acme/widget/zipball/main';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/zephyrus-github-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach ($this->entries() as $entry) {
            unlink($this->directory . '/' . $entry);
        }
        rmdir($this->directory);
    }

    public function testTheBodyLandsInTheTargetFileAndNothingElseRemains(): void
    {
        $github = new FakeGitHub(new Response(200, [], 'PK-archive-bytes'));

        new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip');

        self::assertSame('PK-archive-bytes', file_get_contents($this->directory . '/widget.zip'));
        self::assertSame(['widget.zip'], $this->entries());
    }

    public function testTheFileIsReadableAndWritableByItsOwnerOnly(): void
    {
        $github = new FakeGitHub(new Response(200, [], 'PK-archive-bytes'));
        $umask = umask(0022);

        try {
            new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip');
        } finally {
            umask($umask);
        }

        self::assertSame(0600, fileperms($this->directory . '/widget.zip') & 0777);
    }

    public function testTheBodyIsWrittenThroughTheHandleOfTheTemporaryFileNeverItsPath(): void
    {
        $github = new FakeGitHub(new Response(200, [], 'PK-archive-bytes'));

        new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip');

        self::assertIsClosedResource($github->options()['sink']);
    }

    public function testASinkClosedWithTheResponseBodyAsCurlDoesStillLandsTheFile(): void
    {
        $transport = new Transport(self::curlLike(200, 'PK-archive-bytes'));

        $transport->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip');

        self::assertSame('PK-archive-bytes', file_get_contents($this->directory . '/widget.zip'));
        self::assertSame(['widget.zip'], $this->entries());
    }

    public function testAnErrorBodyWrittenToTheSinkAsCurlDoesIsReadBack(): void
    {
        $transport = new Transport(self::curlLike(404, '{"message":"Not Found"}'));

        $failure = self::thrownBy(fn () => $transport->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip'));

        self::assertSame(NotFoundException::class, $failure::class);
        self::assertSame('GitHub API request GET /repos/acme/widget/zipball/main failed with status 404: Not Found.', $failure->getMessage());
        self::assertSame([], $this->entries());
    }

    public function testAnExistingTargetFileIsReplaced(): void
    {
        file_put_contents($this->directory . '/widget.zip', 'old archive');
        $github = new FakeGitHub(new Response(200, [], 'new archive'));

        new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip');

        self::assertSame('new archive', file_get_contents($this->directory . '/widget.zip'));
    }

    public function testTheRedirectToAnotherHostDropsTheAuthorizationHeader(): void
    {
        $github = new FakeGitHub(
            new Response(302, ['Location' => 'https://codeload.github.com/acme/widget/legacy.zip/refs/heads/main']),
            new Response(200, [], 'PK-archive-bytes'),
        );

        new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip');

        self::assertSame('Bearer ' . self::TOKEN, $github->request(0)->getHeaderLine('Authorization'));
        self::assertSame('codeload.github.com', $github->request(1)->getUri()->getHost());
        self::assertFalse($github->request(1)->hasHeader('Authorization'));
        self::assertSame('PK-archive-bytes', file_get_contents($this->directory . '/widget.zip'));
    }

    public function testA404LeavesNoTemporaryFileAndKeepsTheExistingTarget(): void
    {
        file_put_contents($this->directory . '/widget.zip', 'old archive');
        $github = new FakeGitHub(FakeGitHub::json(['message' => 'Not Found'], 404));

        $failure = self::thrownBy(fn () => new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip'));

        self::assertSame(NotFoundException::class, $failure::class);
        self::assertSame('GitHub API request GET /repos/acme/widget/zipball/main failed with status 404: Not Found.', $failure->getMessage());
        self::assertSame(['widget.zip'], $this->entries());
        self::assertSame('old archive', file_get_contents($this->directory . '/widget.zip'));
    }

    public function testATransportFailureLeavesNoTemporaryFile(): void
    {
        $github = new FakeGitHub(FakeGitHub::connectionFailure());

        $failure = self::thrownBy(fn () => new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip'));

        self::assertSame(GitHubException::class, $failure::class);
        self::assertSame([], $this->entries());
    }

    public function testAMissingTargetDirectoryIsRefusedBeforeAnyRequest(): void
    {
        $github = new FakeGitHub(new Response(200, [], 'PK'));

        $refusal = self::thrownBy(fn () => new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/missing/widget.zip'));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The directory of the download target must exist and be writable.', $refusal->getMessage());
        self::assertSame(0, $github->requestCount());
    }

    public function testATargetDirectoryThatCannotBeWrittenIsRefusedWithoutAFileLeftInTheSystemTemporaryDirectory(): void
    {
        $github = new FakeGitHub(new Response(200, [], 'PK'));
        $before = glob(sys_get_temp_dir() . '/.download-*');
        chmod($this->directory, 0500);

        try {
            if (is_writable($this->directory)) {
                self::markTestSkipped('The process writes in a read-only directory anyway (it runs as root).');
            }
            $refusal = self::thrownBy(fn () => new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory . '/widget.zip'));
        } finally {
            chmod($this->directory, 0700);
        }

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The directory of the download target must exist and be writable.', $refusal->getMessage());
        self::assertSame(0, $github->requestCount());
        self::assertSame($before, glob(sys_get_temp_dir() . '/.download-*'));
    }

    public function testADirectoryAsTargetIsRefusedBeforeAnyRequest(): void
    {
        $github = new FakeGitHub(new Response(200, [], 'PK'));

        $refusal = self::thrownBy(fn () => new Transport($github->client)->download(self::ZIPBALL, self::TOKEN, $this->directory));

        self::assertSame(\InvalidArgumentException::class, $refusal::class);
        self::assertSame('The download target must be a file path, not a directory.', $refusal->getMessage());
        self::assertSame(0, $github->requestCount());
    }

    /**
     * Returns a client that answers as the curl handler does: the body goes into the sink, which then
     * becomes the response body.
     */
    private static function curlLike(int $status, string $body): Client
    {
        return new Client(['handler' => static function (RequestInterface $request, array $options) use ($status, $body): PromiseInterface {
            $sink = Utils::streamFor($options['sink']);
            $sink->write($body);
            return Create::promiseFor(new Response($status, [], $sink));
        }]);
    }

    /**
     * @return list<string>
     */
    private function entries(): array
    {
        return array_values(array_diff(scandir($this->directory) ?: [], ['.', '..']));
    }
}
