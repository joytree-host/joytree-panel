<?php

namespace Pterodactyl\Http\Controllers\Base;

use Illuminate\Http\Request;
use Pterodactyl\Models\StoreListing;
use Pterodactyl\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves the pictures of store listings. Only files that belong to the listing are served, and the pictures of a
 * listing that is not approved yet are shown only to its author and to administrators.
 */
class StoreMediaController extends Controller
{
    public function __invoke(Request $request, int $listing, string $file): BinaryFileResponse
    {
        $row = StoreListing::query()->find($listing);
        if (!$row || !preg_match('/^[a-f0-9]{32}\.(webp|png)$/', $file)) {
            throw new NotFoundHttpException();
        }

        $visible = $row->status === StoreListing::APPROVED
            || $row->user_id === $request->user()->id
            || $request->user()->root_admin;
        $path = $visible ? $row->filePath($file) : null;
        if ($path === null) {
            throw new NotFoundHttpException();
        }

        return response()->file($path, [
            'Content-Type' => str_ends_with($file, '.webp') ? 'image/webp' : 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
            'Content-Disposition' => 'inline',
        ]);
    }
}
