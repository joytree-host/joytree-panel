<?php

namespace Pterodactyl\Models;

use Illuminate\Support\Facades\Storage;
use Pterodactyl\Services\Store\ListingLinks;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Joytree: a bot or game somebody published in the store.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type bot|game
 * @property string $name
 * @property string $tagline
 * @property string $description
 * @property string $category
 * @property string|null $icon
 * @property string[]|null $screenshots
 * @property string[]|null $features
 * @property string|null $how_to
 * @property string|null $video_url
 * @property string|null $repo
 * @property string|null $website_url
 * @property array<int, array{type: string, url: string}>|null $links
 * @property string $status pending|approved|rejected
 * @property string|null $reject_reason
 * @property \Carbon\CarbonImmutable|null $reviewed_at
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Pterodactyl\Models\User $user
 */
class StoreListing extends Model
{
    public const RESOURCE_NAME = 'store_listing';

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    /** The categories a listing can be in, per type. */
    public const CATEGORIES = [
        'bot' => ['telegram', 'whatsapp', 'discord', 'other'],
        'game' => ['minecraft', 'survival', 'shooter', 'racing', 'other'],
    ];

    protected $table = 'store_listings';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'user_id' => 'integer',
        'screenshots' => 'array',
        'features' => 'array',
        'links' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function directory(): string
    {
        return 'store/' . $this->id;
    }

    /** Absolute path of one of this listing's files, or null when it is not one of them. */
    public function filePath(string $file): ?string
    {
        $known = array_merge($this->icon ? [$this->icon] : [], $this->screenshots ?? []);
        if (!in_array($file, $known, true)) {
            return null;
        }

        $path = Storage::disk('local')->path($this->directory() . '/' . $file);

        return is_file($path) ? $path : null;
    }

    public function deleteFiles(): void
    {
        Storage::disk('local')->deleteDirectory($this->directory());
    }

    private function url(string $file): string
    {
        return '/store-media/' . $this->id . '/' . $file;
    }

    /**
     * What the front end gets. The description and names are plain text; the page escapes them.
     *
     * @return array<string, mixed>
     */
    public function toPublic(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'tagline' => $this->tagline,
            'description' => $this->description,
            'category' => $this->category,
            'features' => $this->features ?? [],
            'how_to' => $this->how_to,
            'links' => $this->links ?? [],
            'status' => $this->status,
            'reject_reason' => $this->reject_reason,
            'icon' => $this->icon ? $this->url($this->icon) : null,
            'screenshots' => array_map(fn ($f) => $this->url($f), $this->screenshots ?? []),
            'screenshot_files' => $this->screenshots ?? [],
            'video' => ListingLinks::video($this->video_url),
            'repo' => $this->repo,
            'website_url' => $this->website_url,
            'author' => $this->user ? $this->user->username : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
