<?php

namespace Pterodactyl\Http\Requests\Api\Client\Bots;

use Pterodactyl\Services\Bots\GitHubSearch;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class SearchBotsRequest extends ClientApiRequest
{
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'platform' => ['sometimes', 'in:all,' . implode(',', array_keys(GitHubSearch::PLATFORMS))],
            'language' => ['sometimes', 'nullable', 'in:' . implode(',', GitHubSearch::LANGUAGES)],
            'sort' => ['sometimes', 'in:' . implode(',', GitHubSearch::SORTS)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
