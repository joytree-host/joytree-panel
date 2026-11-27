<?php

namespace Pterodactyl\Services\Store;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerStoreInstall;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Store\Sources\Spigot;
use Pterodactyl\Services\Store\Sources\Modrinth;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * Joytree: installs and removes single-file store items (plugins, mods, datapacks).
 * The browser only ever names a project and a version; the panel works out the download
 * address itself and only ever lets a node fetch from a short list of trusted hosts.
 */
class StoreInstaller
{
    public function __construct(
        private Modrinth $modrinth,
        private Spigot $spigot,
        private DaemonFileRepository $files,
    ) {
    }

    /**
     * @return array{install: ServerStoreInstall, dependencies: string[], replaced: bool}
     *
     * @throws DisplayException
     */
    public function installFile(Server $server, ServerProfile $profile, string $source, string $type, string $projectId, string $versionId, bool $mayReplace): array
    {
        if ($source === Spigot::SOURCE) {
            return $this->installSpigot($server, $type, $projectId, $mayReplace);
        }

        return $this->installModrinth($server, $profile, $type, $projectId, $versionId, $mayReplace);
    }

    private function installModrinth(Server $server, ServerProfile $profile, string $type, string $projectId, string $versionId, bool $mayReplace): array
    {
        $project = $this->modrinth->project($projectId);
        $expected = $type === 'datapack' ? 'datapack' : 'mod';
        if (($project['project_type'] ?? null) !== $expected) {
            throw new DisplayException('That project is not a ' . $type . '.');
        }
        if ($type === 'mod' && ($project['server_side'] ?? '') === 'unsupported') {
            throw new DisplayException('This mod only works on the client, so it cannot be installed on a server.');
        }
        $projectId = $project['id'];

        $version = $this->modrinth->resolveVersion($projectId, $versionId);
        $directory = $this->directoryFor($server, $type);
        $item = $this->describe($version, $type);

        $dependencies = [];
        $dependencyItems = [];
        if ($type !== 'datapack') {
            $required = $this->modrinth->requiredDependencies($version, [$projectId]);
            $summaries = $this->modrinth->projectSummaries(array_column($required, 'project_id'));
            foreach ($required as $dependency) {
                // already installed from the store, or already present: leave it alone
                $exists = ServerStoreInstall::query()
                    ->where('server_id', $server->id)->where('source', Modrinth::SOURCE)
                    ->where('project_id', $dependency['project_id'])->exists();
                if ($exists) {
                    continue;
                }
                $dependencyItems[] = [$dependency, $summaries[$dependency['project_id']] ?? null];
            }
        }

        $replaced = $this->removePrevious($server, Modrinth::SOURCE, $projectId, $mayReplace);

        $this->pull($server, $directory, $item['filename'], $item['url']);
        $install = $this->record($server, [
            'source' => Modrinth::SOURCE,
            'type' => $type,
            'project_id' => $projectId,
        ], [
            'version_id' => $version['id'],
            'title' => $project['title'] ?? $project['slug'],
            'version_name' => $version['version_number'] ?? $version['name'] ?? null,
            'icon_url' => $project['icon_url'] ?? null,
            'project_url' => 'https://modrinth.com/project/' . ($project['slug'] ?? $projectId),
            'directory' => $directory,
            'filename' => $item['filename'],
            'message' => null,
        ]);

        foreach ($dependencyItems as [$dependency, $summary]) {
            try {
                $dep = $this->describe($dependency, $type);
                $this->pull($server, $directory, $dep['filename'], $dep['url']);
                $this->record($server, [
                    'source' => Modrinth::SOURCE,
                    'type' => $type,
                    'project_id' => $dependency['project_id'],
                ], [
                    'version_id' => $dependency['id'],
                    'title' => $summary['title'] ?? $dep['filename'],
                    'version_name' => $dependency['version_number'] ?? null,
                    'icon_url' => $summary['icon_url'] ?? null,
                    'project_url' => 'https://modrinth.com/project/' . ($summary['slug'] ?? $dependency['project_id']),
                    'directory' => $directory,
                    'filename' => $dep['filename'],
                    'message' => 'Installed automatically because ' . ($project['title'] ?? 'another item') . ' needs it.',
                ]);
                $dependencies[] = $summary['title'] ?? $dep['filename'];
            } catch (DisplayException) {
                // the main file is already on its way; a dependency we cannot place is reported by the UI check
            }
        }

        return ['install' => $install, 'dependencies' => $dependencies, 'replaced' => $replaced];
    }

    private function installSpigot(Server $server, string $type, string $projectId, bool $mayReplace): array
    {
        if ($type !== 'plugin') {
            throw new DisplayException('SpigotMC only has plugins.');
        }
        if (!ctype_digit($projectId)) {
            throw new DisplayException('Invalid SpigotMC resource.');
        }

        $resource = $this->spigot->resource((int) $projectId);
        if (!$this->spigot->installable($resource)) {
            throw new DisplayException('This plugin cannot be installed in one click (it is paid, hosted elsewhere or not a plain jar). Open its SpigotMC page instead.');
        }
        $size = $this->spigot->sizeInBytes($resource);
        if ($size > (int) config('joytree_store.max_file_bytes')) {
            throw new DisplayException('That file is too large to install from the store.');
        }

        $versions = $this->spigot->versions((int) $projectId);
        $filename = Safe::filename($versions[0]['filename'] ?? '', ['jar']);
        if ($filename === null) {
            throw new DisplayException('Could not work out a safe file name for that plugin.');
        }
        $url = $this->spigot->downloadUrl((int) $projectId);
        if (!Safe::allowedUrl($url, config('joytree_store.download_hosts'))) {
            throw new DisplayException('The download address is not on a trusted host.');
        }

        $directory = $this->directoryFor($server, 'plugin');
        $replaced = $this->removePrevious($server, Spigot::SOURCE, (string) $projectId, $mayReplace);
        $this->pull($server, $directory, $filename, $url);

        $install = $this->record($server, [
            'source' => Spigot::SOURCE,
            'type' => 'plugin',
            'project_id' => (string) $projectId,
        ], [
            'version_id' => 'latest',
            'title' => $resource['name'] ?? ('Resource ' . $projectId),
            'version_name' => $versions[0]['version_number'] ?? null,
            'icon_url' => rtrim(config('joytree_store.spiget_api'), '/') . '/resources/' . $projectId . '/icon',
            'project_url' => 'https://www.spigotmc.org/resources/' . $projectId . '/',
            'directory' => $directory,
            'filename' => $filename,
            'message' => null,
        ]);

        return ['install' => $install, 'dependencies' => [], 'replaced' => $replaced];
    }

    /**
     * Deletes the file(s) an install put on the server and forgets the record.
     */
    public function uninstall(Server $server, ServerStoreInstall $install): void
    {
        if ($install->type === 'modpack') {
            $this->deletePaths($server, (array) $install->files);
        } elseif ($install->directory && $install->filename) {
            $this->deletePaths($server, [trim($install->directory, '/') . '/' . $install->filename]);
        }

        $install->delete();
    }

    /**
     * Deletes the given server-relative paths (best effort: a file that is already gone is fine).
     *
     * @param string[] $paths
     */
    public function deletePaths(Server $server, array $paths): void
    {
        $byDirectory = [];
        foreach ($paths as $path) {
            $path = ltrim((string) $path, '/');
            if ($path === '' || str_contains($path, '..')) {
                continue;
            }
            $byDirectory[dirname($path) === '.' ? '/' : '/' . dirname($path)][] = basename($path);
        }

        foreach ($byDirectory as $directory => $names) {
            try {
                $this->files->setServer($server)->deleteFiles($directory, $names);
            } catch (DaemonConnectionException) {
                // missing file or folder: nothing to remove
            }
        }
    }

    /**
     * The install records for a server, each with a check whether the file really is on disk.
     *
     * @return array<int, array>
     */
    public function installedWithPresence(Server $server): array
    {
        $installs = $server->storeInstalls()->orderByDesc('updated_at')->get();

        $listings = [];
        foreach ($installs->pluck('directory')->filter()->unique() as $directory) {
            try {
                $names = [];
                foreach ($this->files->setServer($server)->getDirectory($directory) as $entry) {
                    if (!empty($entry['file'])) {
                        $names[] = $entry['name'];
                    }
                }
                $listings[$directory] = $names;
            } catch (DaemonConnectionException) {
                $listings[$directory] = null;
            }
        }

        return $installs->map(function (ServerStoreInstall $install) use ($listings) {
            $row = $install->toApi();
            $row['present'] = null;
            if ($install->type !== 'modpack' && $install->directory && $install->filename && array_key_exists($install->directory, $listings)) {
                $row['present'] = $listings[$install->directory] === null ? null : in_array($install->filename, $listings[$install->directory], true);
            }

            return $row;
        })->all();
    }

    /** Server-relative folder each kind of item goes in. */
    public function directoryFor(Server $server, string $type): string
    {
        return match ($type) {
            'plugin' => '/plugins',
            'mod' => '/mods',
            'datapack' => '/' . $this->levelName($server) . '/datapacks',
            default => throw new DisplayException('Unsupported project type.'),
        };
    }

    private function levelName(Server $server): string
    {
        try {
            $properties = $this->files->setServer($server)->getContent('/server.properties', 256 * 1024);
            if (preg_match('/^level-name=(.*)$/m', $properties, $m)) {
                $name = trim($m[1]);
                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.\-]{0,63}$/', $name) && !str_contains($name, '..')) {
                    return $name;
                }
            }
        } catch (\Throwable) {
            // no server.properties yet: the server has not started once
        }

        return 'world';
    }

    /** @return array{url: string, filename: string} */
    private function describe(array $version, string $type): array
    {
        $file = $this->modrinth->primaryFile($version);
        if ($file === null) {
            throw new DisplayException('That version has no downloadable file.');
        }
        if (!Safe::allowedUrl((string) ($file['url'] ?? ''), config('joytree_store.download_hosts'))) {
            throw new DisplayException('The download address is not on a trusted host.');
        }
        if ((int) ($file['size'] ?? 0) > (int) config('joytree_store.max_file_bytes')) {
            throw new DisplayException('That file is too large to install from the store.');
        }

        $filename = Safe::filename((string) ($file['filename'] ?? ''), $type === 'datapack' ? ['zip'] : ['jar']);
        if ($filename === null) {
            throw new DisplayException('That version\'s file is not a ' . ($type === 'datapack' ? '.zip' : '.jar') . ' file, so it cannot be installed here.');
        }

        return ['url' => $file['url'], 'filename' => $filename];
    }

    /** Replaces an earlier install of the same project, if the user is allowed to delete files. */
    private function removePrevious(Server $server, string $source, string $projectId, bool $mayReplace): bool
    {
        $previous = ServerStoreInstall::query()
            ->where('server_id', $server->id)->where('source', $source)->where('project_id', $projectId)->first();
        if (!$previous) {
            return false;
        }
        if (!$mayReplace) {
            throw new DisplayException('This is already installed. Replacing it needs the "delete files" permission.');
        }
        if ($previous->directory && $previous->filename) {
            $this->deletePaths($server, [trim($previous->directory, '/') . '/' . $previous->filename]);
        }

        return true;
    }

    private function record(Server $server, array $keys, array $values): ServerStoreInstall
    {
        return ServerStoreInstall::query()->updateOrCreate(
            ['server_id' => $server->id] + $keys,
            $values + ['status' => ServerStoreInstall::STATUS_DONE, 'progress' => 100, 'files' => null],
        );
    }

    /** Makes sure the folder exists, then asks the node to download the file in the background. */
    private function pull(Server $server, string $directory, string $filename, string $url): void
    {
        $this->ensureDirectory($server, $directory);
        $this->files->setServer($server)->pull($url, $directory, [
            'filename' => $filename,
            'use_header' => false,
            'foreground' => false,
        ]);
    }

    public function ensureDirectory(Server $server, string $directory): void
    {
        $built = '';
        foreach (array_filter(explode('/', trim($directory, '/')), 'strlen') as $segment) {
            try {
                $this->files->setServer($server)->createDirectory($segment, $built === '' ? '/' : $built);
            } catch (DaemonConnectionException) {
                // it already exists, or the real problem will show on the next call
            }
            $built .= '/' . $segment;
        }
    }
}
