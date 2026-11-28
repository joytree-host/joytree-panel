<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\ServerDiscordSetting;
use Pterodactyl\Services\Discord\DiscordEmbedBuilder;
use Pterodactyl\Services\Discord\DiscordWebhookClient;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Http\Requests\Api\Client\Servers\GetServerRequest;
use Pterodactyl\Exceptions\Service\Discord\DiscordWebhookException;
use Pterodactyl\Http\Requests\Api\Client\Servers\Discord\ManageDiscordRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Discord\UpdateDiscordRequest;

/**
 * JOYTREE: Discord live status embed and crash alert settings of a server.
 */
class DiscordController extends ClientApiController
{
    public function __construct(private DiscordWebhookClient $webhook)
    {
        parent::__construct();
    }

    public function show(GetServerRequest $request, Server $server): JsonResponse
    {
        return $this->respond($server, $server->discordSettings);
    }

    public function update(UpdateDiscordRequest $request, Server $server): JsonResponse
    {
        $settings = ServerDiscordSetting::query()->firstOrNew(['server_id' => $server->id]);

        $webhookChanged = false;
        if ($request->has('webhook_url')) {
            $new = filled($request->input('webhook_url')) ? $request->input('webhook_url') : null;
            $webhookChanged = $new !== $settings->webhook_url;
            $settings->webhook_url = $new;
        }

        $settings->status_enabled = $request->boolean('status_enabled');
        $settings->alerts_enabled = $request->boolean('alerts_enabled');
        $settings->show_address = $request->boolean('show_address');
        $settings->mention_owner = $request->boolean('mention_owner');
        $settings->mention_role_id = $request->input('mention_role_id') ?: null;

        if (empty($settings->webhook_url)) {
            if ($settings->status_enabled || $settings->alerts_enabled) {
                throw new DisplayException('Add a Discord webhook URL before turning the status message or crash alerts on.');
            }
            $webhookChanged = true;
        }

        if ($webhookChanged) {
            // a different channel: forget the old message and start the checks over
            $settings->status_message_id = null;
            $settings->last_state = null;
            $settings->last_uptime = null;
            $settings->incident_open = false;
            $settings->failure_count = 0;
        }
        $settings->last_error = null;
        $settings->save();

        Activity::event('server:discord.update')->property([
            'status' => $settings->status_enabled,
            'alerts' => $settings->alerts_enabled,
        ])->log();

        return $this->respond($server, $settings);
    }

    /**
     * Posts a one-off message so the person can see the webhook works.
     *
     * @throws DisplayException
     */
    public function test(ManageDiscordRequest $request, Server $server): Response
    {
        $url = $server->discordSettings?->webhook_url;
        if (empty($url)) {
            throw new DisplayException('Save a Discord webhook URL first.');
        }

        try {
            $this->webhook->send($url, DiscordEmbedBuilder::test(CarbonImmutable::now(), (string) config('app.name')));
        } catch (DiscordWebhookException $exception) {
            throw new DisplayException($exception->webhookIsGone() ? 'Discord says this webhook no longer exists. Create a new one in the channel settings.' : 'Discord did not accept the message (' . $exception->getMessage() . ')');
        }

        Activity::event('server:discord.test')->log();

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    public function destroy(ManageDiscordRequest $request, Server $server): Response
    {
        $server->discordSettings?->delete();

        Activity::event('server:discord.delete')->log();

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    private function respond(Server $server, ?ServerDiscordSetting $settings): JsonResponse
    {
        return new JsonResponse(ServerDiscordSetting::toApi($settings) + [
            // lets the screen explain why "mention the owner" would do nothing
            'owner_linked' => $server->user()->first()?->discordAccount()->exists() ?? false,
        ]);
    }
}
