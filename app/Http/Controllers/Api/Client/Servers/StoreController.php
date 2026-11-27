<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Response;
use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Pterodactyl\Services\Store\Safe;
use Pterodactyl\Models\ServerStoreInstall;
use Pterodactyl\Services\Store\MrpackIndex;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Jobs\Store\InstallModpackJob;
use Pterodactyl\Services\Store\ServerProfile;
use Pterodactyl\Services\Store\StoreInstaller;
use Pterodactyl\Services\Store\Sources\Spigot;
use Pterodactyl\Services\Store\Sources\Modrinth;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Http\Requests\Api\Client\Servers\Store\StoreBrowseRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Store\StoreInstallRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Store\StoreUninstallRequest;

/**
 * Joytree: the one-click plugin & modpack store (Modrinth + SpigotMC).
 */
class StoreController extends ClientApiController
{
    public function __construct(
        private Modrinth $modrinth,
        private Spigot $spigot,
        private StoreInstaller $installer,
    ) {
        parent::__construct();
    }

    /**
     * What the server runs and which kinds of things it can use.
     */
    public function profile(StoreBrowseRequest $request, Server $server): JsonResponse
    {
        $this->ensureEnabled();

        return new JsonResponse(['object' => 'store_profile', 'attributes' => ServerProfile::fromServer($server)->toArray()]);
    }

    public function search(StoreBrowseRequest $request, Server $server): JsonResponse
    {
        $this->ensureEnabled();

        $profile = ServerProfile::fromServer($server);
        $source = $request->input('source', Modrinth::SOURCE);
        $type = $request->input('type', $profile->supports()[0]);
        $query = trim((string) $request->input('q', ''));
        $sort = $request->input('sort', $query === '' ? 'downloads' : 'relevance');
        $page = (int) $request->input('page', 1);

        if ($source === Spigot::SOURCE) {
            if ($type !== 'plugin') {
                throw new DisplayException('SpigotMC only has plugins.');
            }
            $data = $this->spigot->search($query, $sort, $page);
        } else {
            $data = $this->modrinth->search($type, $query, $profile, $request->input('version'), $request->input('loader'), $sort, $page);
        }

        return new JsonResponse(['object' => 'store_results'] + $data);
    }

    public function versions(StoreBrowseRequest $request, Server $server): JsonResponse
    {
        $this->ensureEnabled();

        $request->validate(['id' => 'required']);
        $profile = ServerProfile::fromServer($server);
        $source = $request->input('source', Modrinth::SOURCE);
        $type = $request->input('type', 'plugin');
        $id = (string) $request->input('id');

        if ($source === Spigot::SOURCE) {
            if (!ctype_digit($id)) {
                throw new DisplayException('Invalid SpigotMC resource.');
            }
            $versions = $this->spigot->versions((int) $id);
        } else {
            $loader = $request->input('loader');
            $versions = $this->modrinth->versions($id, $loader ? [$loader] : $profile->loaders($type), $request->input('version'));
        }

        $compatibility = null;
        if ($type === 'modpack' && $versions) {
            // the pack's needs are listed on each version; compare the newest with this server
            $first = $this->modrinth->resolveVersion($id, $versions[0]['id']);
            $needs = MrpackIndex::requirementsFrom(array_filter(['minecraft' => $first['game_versions'][0] ?? null] + $this->loaderDependencies($first)));
            $compatibility = ['requirements' => $needs] + MrpackIndex::compatibility($needs, $profile->family, $profile->version);
        }

        return new JsonResponse(['object' => 'store_versions', 'versions' => $versions, 'modpack' => $compatibility]);
    }

    public function installed(StoreBrowseRequest $request, Server $server): JsonResponse
    {
        $this->ensureEnabled();

        return new JsonResponse(['object' => 'store_installed', 'installs' => $this->installer->installedWithPresence($server)]);
    }

    public function install(StoreInstallRequest $request, Server $server): JsonResponse
    {
        $this->ensureEnabled();

        $source = $request->input('source');
        $type = $request->input('type');
        $id = (string) $request->input('id');
        $versionId = (string) $request->input('version_id');
        $profile = ServerProfile::fromServer($server);

        if ($source === Spigot::SOURCE && $type !== 'plugin') {
            throw new DisplayException('SpigotMC only has plugins.');
        }
        if (!in_array($type, $profile->supports(), true)) {
            throw new DisplayException(sprintf('This looks like a %s server, which cannot use %ss.', $profile->family, $type));
        }

        $mayReplace = $request->user()->can(Permission::ACTION_FILE_DELETE, $server);

        if ($type === 'modpack') {
            return $this->installModpack($server, $profile, $id, $versionId, $mayReplace);
        }

        $result = $this->installer->installFile($server, $profile, $source, $type, $id, $versionId, $mayReplace);
        $install = $result['install'];

        Activity::event('server:store.install')
            ->property('title', $install->title)->property('source', $source)
            ->property('file', $install->filename)->log();

        return new JsonResponse([
            'object' => ServerStoreInstall::RESOURCE_NAME,
            'attributes' => $install->toApi(),
            'dependencies' => $result['dependencies'],
            'replaced' => $result['replaced'],
        ], Response::HTTP_ACCEPTED);
    }

    public function uninstall(StoreUninstallRequest $request, Server $server, int $install): JsonResponse
    {
        $this->ensureEnabled();

        $record = ServerStoreInstall::query()->where('server_id', $server->id)->find($install);
        if (!$record) {
            throw new NotFoundHttpException('That item is not installed from the store.');
        }
        if ($record->isBusy()) {
            throw new DisplayException('Wait for the installation to finish first.');
        }

        $title = $record->title;
        $this->installer->uninstall($server, $record);

        Activity::event('server:store.uninstall')->property('title', $title)->log();

        return new JsonResponse([], Response::HTTP_NO_CONTENT);
    }

    private function installModpack(Server $server, ServerProfile $profile, string $id, string $versionId, bool $mayReplace): JsonResponse
    {
        $project = $this->modrinth->project($id);
        if (($project['project_type'] ?? null) !== 'modpack') {
            throw new DisplayException('That project is not a modpack.');
        }
        $id = $project['id'];

        $version = $this->modrinth->resolveVersion($id, $versionId);
        $needs = MrpackIndex::requirementsFrom(array_filter(['minecraft' => $version['game_versions'][0] ?? null] + $this->loaderDependencies($version)));
        $compat = MrpackIndex::compatibility($needs, $profile->family, $profile->version);
        if (!$compat['ok']) {
            throw new DisplayException(implode(' ', $compat['errors']));
        }

        $existing = ServerStoreInstall::query()->where('server_id', $server->id)->where('source', Modrinth::SOURCE)->where('project_id', $id)->first();
        if ($existing?->isBusy()) {
            throw new DisplayException('This modpack is already being installed.');
        }
        if ($existing && !$mayReplace) {
            throw new DisplayException('This modpack is already installed. Replacing it needs the "delete files" permission.');
        }

        $install = ServerStoreInstall::query()->updateOrCreate(
            ['server_id' => $server->id, 'source' => Modrinth::SOURCE, 'project_id' => $id],
            [
                'type' => 'modpack',
                'version_id' => $version['id'],
                'title' => $project['title'] ?? $project['slug'],
                'version_name' => $version['version_number'] ?? null,
                'icon_url' => $project['icon_url'] ?? null,
                'project_url' => 'https://modrinth.com/project/' . ($project['slug'] ?? $id),
                'status' => ServerStoreInstall::STATUS_PENDING,
                'progress' => 0,
                'message' => 'Waiting for a free worker…',
            ],
        );

        InstallModpackJob::dispatch($install->id);

        Activity::event('server:store.modpack')->property('title', $install->title)->log();

        return new JsonResponse([
            'object' => ServerStoreInstall::RESOURCE_NAME,
            'attributes' => $install->toApi(),
            'warnings' => $compat['warnings'],
        ], Response::HTTP_ACCEPTED);
    }

    /** Modrinth's version objects do not carry the pack's loader versions, so take the loader names. */
    private function loaderDependencies(array $version): array
    {
        $map = ['fabric' => 'fabric-loader', 'quilt' => 'quilt-loader', 'forge' => 'forge', 'neoforge' => 'neoforge'];
        foreach ($version['loaders'] ?? [] as $loader) {
            if (isset($map[$loader])) {
                return [$map[$loader] => '*'];
            }
        }

        return [];
    }

    private function ensureEnabled(): void
    {
        if (!config('joytree_store.enabled')) {
            throw new NotFoundHttpException('The store is turned off on this panel.');
        }
    }
}
