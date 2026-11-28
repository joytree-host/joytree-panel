<?php

namespace Pterodactyl\Http\Controllers\Base;

use Illuminate\Http\Request;
use Pterodactyl\Facades\Activity;
use Illuminate\Http\RedirectResponse;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Discord\DiscordOAuthService;

/**
 * JOYTREE: where Discord sends the browser back to after the user approved (or refused) the link.
 */
class DiscordCallbackController extends Controller
{
    public function __construct(private DiscordOAuthService $oauth)
    {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $code = $request->query('code');
        $state = $request->query('state');

        if ($request->query('error') !== null || !is_string($code) || !is_string($state)) {
            return $this->back('denied');
        }

        try {
            $account = $this->oauth->link($request->user(), $code, $state);
        } catch (DisplayException $exception) {
            // only a short code goes into the URL, never text coming from outside
            return $this->back(str_contains($exception->getMessage(), 'already linked') ? 'taken' : 'failed');
        }

        Activity::event('user:discord.link')->actor($request->user())->property('username', $account->username)->log();

        return $this->back('linked');
    }

    private function back(string $result): RedirectResponse
    {
        return redirect('/account/discord?result=' . $result);
    }
}
