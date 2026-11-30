<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Services\Bots\BotHub;
use Pterodactyl\Services\Bots\GitHubSearch;
use Pterodactyl\Services\Bots\BotDeployer;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Bots\BotHubException;
use Pterodactyl\Http\Requests\Api\Client\Bots\DeployBotRequest;
use Pterodactyl\Http\Requests\Api\Client\Bots\SearchBotsRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Joytree Bot Hub: find Telegram / WhatsApp / Discord bots on GitHub (through their topics) and deploy them.
 */
class BotHubController extends ClientApiController
{
    public function __construct(private BotHub $hub, private BotDeployer $deployer)
    {
        parent::__construct();
    }

    /**
     * What the Hub offers on this panel, so the page can show only what works.
     */
    public function index(SearchBotsRequest $request): JsonResponse
    {
        $this->ensureEnabled();

        $deploy = BotDeployer::enabled();
        $ready = $deploy ? BotDeployer::readyRuntimes() : [];

        return new JsonResponse([
            'platforms' => array_map(fn ($key, $p) => ['id' => $key, 'label' => $p['label'], 'topic' => $p['topic']], array_keys(GitHubSearch::PLATFORMS), GitHubSearch::PLATFORMS),
            'languages' => GitHubSearch::LANGUAGES,
            'deploy' => [
                'enabled' => $deploy && count($ready) > 0,
                'runtimes' => $ready,
                'env_runtimes' => array_values(array_filter($ready, fn ($k) => !empty(config("joytree_bots.deploy.runtimes.$k.variables.env")))),
                'limits' => $deploy ? config('joytree_bots.deploy.limits') : null,
                'max_per_user' => (int) config('joytree_bots.deploy.max_per_user'),
                'price' => BotDeployer::price(),
                'used' => $deploy ? BotDeployer::countFor($request->user()) : 0,
            ],
        ]);
    }

    public function search(SearchBotsRequest $request): JsonResponse
    {
        $this->ensureEnabled();

        try {
            $found = $this->hub->search()->search(
                (string) $request->input('q', ''),
                (string) $request->input('platform', 'all'),
                $request->input('language') ?: null,
                (string) $request->input('sort', 'stars'),
                (int) $request->input('page', 1),
            );
        } catch (BotHubException $e) {
            if ($e->reason === BotHubException::RATE_LIMITED) {
                throw new TooManyRequestsHttpException($e->retryAfter ?: 60, $e->getMessage());
            }
            throw new DisplayException($e->getMessage());
        }

        return new JsonResponse($found);
    }

    /** One repository, in the same shape as a search result. Used by store listings that point at a GitHub bot. */
    public function repo(SearchBotsRequest $request): JsonResponse
    {
        $this->ensureEnabled();

        try {
            $repo = $this->hub->search()->repo((string) $request->query('name', ''));
        } catch (BotHubException $e) {
            if ($e->reason === BotHubException::RATE_LIMITED) {
                throw new TooManyRequestsHttpException($e->retryAfter ?: 60, $e->getMessage());
            }
            throw new DisplayException($e->getMessage());
        }

        return new JsonResponse($repo);
    }

    public function deploy(DeployBotRequest $request): JsonResponse
    {
        $this->ensureEnabled();

        $server = $this->deployer->deploy($request->user(), $request->only(['repo', 'name', 'branch', 'main', 'env']));

        Activity::event('user:bothub.deploy')->property(['repo' => $request->input('repo'), 'server' => $server->uuid])->log();

        return new JsonResponse([
            'identifier' => $server->uuid,
            'short_id' => $server->uuidShort,
            'name' => $server->name,
            'balance' => (int) $request->user()->fresh()->coins,
        ], 201);
    }

    private function ensureEnabled(): void
    {
        if (!BotHub::enabled()) {
            throw new NotFoundHttpException('The Bot Hub is not enabled.');
        }
    }
}
