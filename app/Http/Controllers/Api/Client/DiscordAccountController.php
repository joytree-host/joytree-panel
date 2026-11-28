<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Services\Discord\DiscordOAuthService;

/**
 * JOYTREE: lets a user link or unlink their Discord account.
 */
class DiscordAccountController extends ClientApiController
{
    public function __construct(private DiscordOAuthService $oauth)
    {
        parent::__construct();
    }

    public function index(Request $request): JsonResponse
    {
        $account = $request->user()->discordAccount;

        return new JsonResponse([
            'configured' => $this->oauth->isConfigured(),
            'account' => $account?->toApi(),
        ]);
    }

    /**
     * Returns the Discord page the browser has to be sent to.
     *
     * @throws \Pterodactyl\Exceptions\DisplayException
     */
    public function link(Request $request): JsonResponse
    {
        return new JsonResponse(['url' => $this->oauth->authorizeUrl($request->user())]);
    }

    public function destroy(Request $request): Response
    {
        $account = $request->user()->discordAccount;

        if ($account) {
            $account->delete();
            Activity::event('user:discord.unlink')->log();
        }

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
