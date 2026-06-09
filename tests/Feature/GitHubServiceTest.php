<?php

namespace Tests\Feature;

use App\Models\Repository;
use App\Services\GitHub\GitHubService;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GitHubServiceTest extends TestCase
{
    public static function gitUrlProvider(): array
    {
        return [
            ['git@github.com:acme/app-server.git', 'acme', 'app-server'],
            ['https://github.com/acme/app-server.git', 'acme', 'app-server'],
            ['https://github.com/acme/app-server', 'acme', 'app-server'],
            ['/tmp/local-repo', null, null],
        ];
    }

    #[DataProvider('gitUrlProvider')]
    public function test_parses_owner_and_repo(string $url, ?string $owner, ?string $repo): void
    {
        $parsed = (new GitHubService('token'))->parseRepo($url);

        if ($owner === null) {
            $this->assertNull($parsed);
        } else {
            $this->assertSame(['owner' => $owner, 'repo' => $repo], $parsed);
        }
    }

    public function test_not_supported_without_token(): void
    {
        $repo = new Repository(['git_url' => 'git@github.com:acme/app-server.git']);

        $this->assertFalse((new GitHubService(null))->supports($repo));
        $this->assertTrue((new GitHubService('token'))->supports($repo));
    }

    public function test_creates_pull_request(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response([
                'number' => 42,
                'html_url' => 'https://github.com/acme/app-server/pull/42',
            ], 201),
        ]);

        $repo = new Repository([
            'git_url' => 'git@github.com:acme/app-server.git',
            'default_branch' => 'main',
        ]);

        $pr = (new GitHubService('ghp_token'))
            ->createPullRequest($repo, 'タイトル', '本文', 'feature/hermes-1', 'main');

        $this->assertSame(42, $pr['number']);
        $this->assertSame('https://github.com/acme/app-server/pull/42', $pr['url']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.github.com/repos/acme/app-server/pulls'
                && $request['head'] === 'feature/hermes-1'
                && $request['base'] === 'main'
                && $request->hasHeader('Authorization', 'Bearer ghp_token');
        });
    }
}
