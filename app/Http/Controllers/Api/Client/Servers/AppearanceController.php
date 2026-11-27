<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Support\Str;
use Illuminate\Http\Response;
use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Illuminate\Support\Facades\Storage;
use Pterodactyl\Models\ServerAppearance;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Http\Requests\Api\Client\Servers\GetServerRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Appearance\DeleteBannerRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Appearance\UpdateAppearanceRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Appearance\UploadBannerRequest;

/**
 * Joytree: lets a server have its own icon, accent colour and banner image.
 */
class AppearanceController extends ClientApiController
{
    /**
     * Sets the icon and accent colour. Sending null for a field clears it.
     */
    public function update(UpdateAppearanceRequest $request, Server $server): JsonResponse
    {
        $appearance = ServerAppearance::query()->firstOrNew(['server_id' => $server->id]);
        $appearance->icon = $request->input('icon') !== '' ? $request->input('icon') : null;
        $appearance->accent = $request->input('accent') ? strtolower($request->input('accent')) : null;
        $appearance->save();

        Activity::event('server:appearance.update')->log();

        return new JsonResponse(ServerAppearance::toApi($appearance, $server->uuid));
    }

    /**
     * Stores a new banner image, replacing any previous one.
     */
    public function uploadBanner(UploadBannerRequest $request, Server $server): JsonResponse
    {
        $file = $request->file('banner');
        // never trust the client's file name or extension: derive both from the detected content type
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $appearance = ServerAppearance::query()->firstOrNew(['server_id' => $server->id]);
        $this->deleteStoredBanner($appearance);

        $name = Str::lower(Str::random(24)) . '.' . $extension;
        Storage::disk('local')->putFileAs(ServerAppearance::BANNER_DIRECTORY, $file, $name);

        $appearance->banner = $name;
        $appearance->save();

        Activity::event('server:appearance.update')->log();

        return new JsonResponse(ServerAppearance::toApi($appearance, $server->uuid));
    }

    /**
     * Removes the banner image.
     */
    public function deleteBanner(DeleteBannerRequest $request, Server $server): Response
    {
        $appearance = ServerAppearance::query()->where('server_id', $server->id)->first();
        if ($appearance) {
            $this->deleteStoredBanner($appearance);
            $appearance->banner = null;
            $appearance->save();

            Activity::event('server:appearance.update')->log();
        }

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * Streams the banner to anyone who can see the server.
     */
    public function banner(GetServerRequest $request, Server $server): StreamedResponse
    {
        $appearance = ServerAppearance::query()->where('server_id', $server->id)->first();
        $path = ServerAppearance::BANNER_DIRECTORY . '/' . ($appearance?->banner ?? '');

        // basename() keeps a damaged database value from ever pointing outside the banner folder
        if (!$appearance?->banner || basename($appearance->banner) !== $appearance->banner || !Storage::disk('local')->exists($path)) {
            throw new NotFoundHttpException('This server has no banner.');
        }

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function deleteStoredBanner(ServerAppearance $appearance): void
    {
        if ($appearance->banner && basename($appearance->banner) === $appearance->banner) {
            Storage::disk('local')->delete(ServerAppearance::BANNER_DIRECTORY . '/' . $appearance->banner);
        }
    }
}
