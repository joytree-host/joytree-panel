<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Throwable;
use RuntimeException;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Pterodactyl\Models\StoreListing;
use Pterodactyl\Facades\Activity;
use Illuminate\Support\Facades\Storage;
use Pterodactyl\Services\Store\ListingLinks;
use Pterodactyl\Services\Store\ListingImages;
use Pterodactyl\Exceptions\DisplayException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Joytree community store: everybody can read approved listings; a signed-in user can publish, change and remove
 * their own.
 */
class StoreListingController extends ClientApiController
{
    /** Approved listings, newest first. */
    public function index(Request $request): JsonResponse
    {
        $query = StoreListing::query()->with('user')->where('status', StoreListing::APPROVED);

        if (in_array($request->query('type'), ['bot', 'game'], true)) {
            $query->where('type', $request->query('type'));
        }
        if (is_string($request->query('q')) && trim($request->query('q')) !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($request->query('q'))) . '%';
            $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('tagline', 'like', $like)->orWhere('description', 'like', $like));
        }

        return new JsonResponse(['data' => $query->orderByDesc('id')->limit(60)->get()->map->toPublic()->values()]);
    }

    /** The signed-in user's own listings, whatever their status, and the limits the form should respect. */
    public function mine(Request $request): JsonResponse
    {
        $rows = StoreListing::query()->with('user')->where('user_id', $request->user()->id)->orderByDesc('id')->get();

        return new JsonResponse([
            'data' => $rows->map->toPublic()->values(),
            'limits' => [
                'max_listings' => (int) config('joytree_listings.max_per_user'),
                'max_screenshots' => (int) config('joytree_listings.max_screenshots'),
                'auto_approve' => $this->autoApprove($request),
                'categories' => StoreListing::CATEGORIES,
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $listing = StoreListing::query()->with('user')->find($id);
        if (!$listing || !$this->canSee($request, $listing)) {
            throw new NotFoundHttpException('That listing does not exist.');
        }

        return new JsonResponse(['data' => $listing->toPublic()]);
    }

    public function store(Request $request): JsonResponse
    {
        if (StoreListing::query()->where('user_id', $request->user()->id)->count() >= (int) config('joytree_listings.max_per_user')) {
            throw new DisplayException('You have reached the limit of ' . config('joytree_listings.max_per_user') . ' listings. Delete one to publish another.');
        }

        $data = $this->validated($request, true);

        $listing = StoreListing::query()->create([
            'user_id' => $request->user()->id,
            'type' => $data['type'],
            'name' => $data['name'],
            'tagline' => $data['tagline'],
            'description' => $data['description'],
            'category' => $data['category'],
            'features' => $data['features'],
            'how_to' => $data['how_to'],
            'links' => $data['links'],
            'video_url' => $data['video_url'],
            'repo' => $data['repo'],
            'website_url' => $data['website_url'],
            'status' => $this->autoApprove($request) ? StoreListing::APPROVED : StoreListing::PENDING,
            'reviewed_at' => $this->autoApprove($request) ? now() : null,
        ]);

        try {
            $this->saveImages($request, $listing, []);
        } catch (Throwable $e) {
            $listing->deleteFiles();
            $listing->delete();

            throw $e instanceof DisplayException ? $e : new DisplayException('The images could not be saved.');
        }

        Activity::event('user:store.publish')->property(['listing' => $listing->id, 'name' => $listing->name])->log();

        return new JsonResponse(['data' => $listing->load('user')->toPublic()], 201);
    }

    /** Sent as a POST with the same fields as a new listing, so that files can travel with it. */
    public function update(Request $request, int $id): JsonResponse
    {
        $listing = StoreListing::query()->where('user_id', $request->user()->id)->find($id);
        if (!$listing) {
            throw new NotFoundHttpException('That listing does not exist.');
        }

        $data = $this->validated($request, false);
        $previousFiles = array_merge($listing->icon ? [$listing->icon] : [], $listing->screenshots ?? []);

        $listing->fill([
            'type' => $data['type'],
            'name' => $data['name'],
            'tagline' => $data['tagline'],
            'description' => $data['description'],
            'category' => $data['category'],
            'features' => $data['features'],
            'how_to' => $data['how_to'],
            'links' => $data['links'],
            'video_url' => $data['video_url'],
            'repo' => $data['repo'],
            'website_url' => $data['website_url'],
        ]);

        $keep = array_values(array_intersect((array) $request->input('keep_screenshots', []), $listing->screenshots ?? []));
        $this->saveImages($request, $listing, $keep);

        // Whatever is no longer used goes away.
        $used = array_merge($listing->icon ? [$listing->icon] : [], $listing->screenshots ?? []);
        foreach (array_diff($previousFiles, $used) as $gone) {
            Storage::disk('local')->delete($listing->directory() . '/' . $gone);
        }

        // A changed listing is looked at again before it is shown.
        $auto = $this->autoApprove($request);
        $listing->status = $auto ? StoreListing::APPROVED : StoreListing::PENDING;
        $listing->reject_reason = null;
        $listing->reviewed_at = $auto ? now() : null;
        $listing->save();

        Activity::event('user:store.update')->property(['listing' => $listing->id])->log();

        return new JsonResponse(['data' => $listing->load('user')->toPublic()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $listing = StoreListing::query()->find($id);
        if (!$listing || ($listing->user_id !== $request->user()->id && !$request->user()->root_admin)) {
            throw new NotFoundHttpException('That listing does not exist.');
        }

        $listing->deleteFiles();
        $listing->delete();

        Activity::event('user:store.delete')->property(['listing' => $id])->log();

        return new JsonResponse([], 204);
    }

    private function autoApprove(Request $request): bool
    {
        return $request->user()->root_admin || (bool) config('joytree_listings.auto_approve');
    }

    private function canSee(Request $request, StoreListing $listing): bool
    {
        return $listing->status === StoreListing::APPROVED
            || $listing->user_id === $request->user()->id
            || $request->user()->root_admin;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        $max = (int) config('joytree_listings.max_screenshots');
        $type = is_string($request->input('type')) ? $request->input('type') : '';

        $data = $request->validate([
            'type' => ['required', Rule::in(['bot', 'game'])],
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'tagline' => ['required', 'string', 'min:3', 'max:100'],
            'description' => ['required', 'string', 'min:10', 'max:4000'],
            'category' => ['required', 'string', Rule::in(StoreListing::CATEGORIES[$type] ?? [])],
            'icon' => [$creating ? 'required' : 'nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'screenshots' => ['sometimes', 'array', 'max:' . $max],
            'screenshots.*' => ['file', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'keep_screenshots' => ['sometimes', 'array', 'max:' . $max],
            'keep_screenshots.*' => ['string', 'max:64'],
            'features' => ['sometimes', 'array', 'max:10'],
            'features.*' => ['nullable', 'string', 'max:80'],
            'how_to' => ['nullable', 'string', 'max:2000'],
            'links' => ['sometimes', 'array', 'max:8'],
            'links.*.type' => ['required', 'string', Rule::in(array_keys(ListingLinks::COMMUNITY))],
            'links.*.url' => ['required', 'string', 'max:255'],
            'video_url' => ['nullable', 'string', 'max:255'],
            'repo' => ['nullable', 'string', 'max:140'],
            'website_url' => ['nullable', 'string', 'max:255'],
        ]);

        $video = trim((string) ($data['video_url'] ?? ''));
        if ($video !== '' && ListingLinks::video($video) === null) {
            throw new DisplayException('Use a YouTube or Vimeo link for the video.');
        }

        $repo = trim((string) ($data['repo'] ?? ''));
        if ($repo !== '' && ListingLinks::github($repo) === null) {
            throw new DisplayException('The repository must be a GitHub address like github.com/owner/name.');
        }

        $site = trim((string) ($data['website_url'] ?? ''));
        if ($site !== '' && ListingLinks::website($site) === null) {
            throw new DisplayException('The website must be a normal http or https address.');
        }

        if ($repo === '' && $site === '') {
            throw new DisplayException('Add a GitHub repository or a website so people know where to get it.');
        }
        if ($type === 'game' && $repo !== '' && $site === '') {
            // a game is joined or visited, not deployed from a repository
            throw new DisplayException('Games need a website or a server address page. Repositories are for bots.');
        }

        $features = array_values(array_filter(array_map(fn ($f) => trim((string) $f), (array) ($data['features'] ?? [])), fn ($f) => $f !== ''));

        $links = [];
        foreach ((array) ($data['links'] ?? []) as $link) {
            $clean = ListingLinks::community($link['type'], $link['url']);
            if ($clean === null) {
                throw new DisplayException('The ' . $link['type'] . ' link does not look like a ' . $link['type'] . ' address.');
            }
            // the same address twice is shown once
            $links[$clean] = ['type' => $link['type'], 'url' => $clean];
        }

        $count = count($request->file('screenshots', [])) + count((array) $request->input('keep_screenshots', []));
        if ($count > $max) {
            throw new DisplayException("You can add up to $max screenshots.");
        }

        return [
            'type' => $data['type'],
            'name' => trim($data['name']),
            'tagline' => trim($data['tagline']),
            'description' => trim($data['description']),
            'category' => $data['category'],
            'features' => $features,
            'how_to' => trim((string) ($data['how_to'] ?? '')) ?: null,
            'links' => array_values($links),
            'video_url' => $video !== '' ? ListingLinks::video($video)['url'] : null,
            'repo' => $repo !== '' ? ListingLinks::github($repo) : null,
            'website_url' => $site !== '' ? ListingLinks::website($site) : null,
        ];
    }

    /**
     * Writes the icon and the new screenshots, and sets the icon and screenshots columns (not saved here).
     *
     * @param string[] $keep names of existing screenshots that stay
     */
    private function saveImages(Request $request, StoreListing $listing, array $keep): void
    {
        $dir = Storage::disk('local')->path($listing->directory());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new DisplayException('The images could not be saved.');
        }
        $ext = ListingImages::extension();

        try {
            if ($request->hasFile('icon')) {
                $name = Str::lower(Str::random(32)) . '.' . $ext;
                ListingImages::process($request->file('icon')->getRealPath(), $dir . '/' . $name, 512);
                $listing->icon = $name;
            }

            $shots = $keep;
            foreach ((array) $request->file('screenshots', []) as $file) {
                $name = Str::lower(Str::random(32)) . '.' . $ext;
                ListingImages::process($file->getRealPath(), $dir . '/' . $name, null, 1280);
                $shots[] = $name;
            }
            $listing->screenshots = $shots;
            $listing->save();
        } catch (RuntimeException $e) {
            throw new DisplayException($e->getMessage());
        }
    }
}
