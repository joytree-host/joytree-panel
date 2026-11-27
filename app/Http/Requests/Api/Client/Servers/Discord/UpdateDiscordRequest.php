<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Discord;

use Illuminate\Validation\Rule;
use Pterodactyl\Services\Discord\DiscordWebhookClient;

class UpdateDiscordRequest extends ManageDiscordRequest
{
    public function rules(): array
    {
        return [
            // left out = keep the saved webhook; null or "" = remove it
            'webhook_url' => ['sometimes', 'nullable', 'string', 'max:300', Rule::when(
                fn () => filled($this->input('webhook_url')),
                ['regex:' . DiscordWebhookClient::WEBHOOK_PATTERN]
            )],
            'status_enabled' => ['required', 'boolean'],
            'alerts_enabled' => ['required', 'boolean'],
            'show_address' => ['required', 'boolean'],
            'mention_owner' => ['required', 'boolean'],
            'mention_role_id' => ['present', 'nullable', 'string', 'regex:/^\d{15,25}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'webhook_url.regex' => 'That is not a Discord webhook URL. It should look like https://discord.com/api/webhooks/123456789012345678/abc...',
            'mention_role_id.regex' => 'A Discord role id is a number of 15 to 25 digits.',
        ];
    }
}
