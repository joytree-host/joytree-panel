<?php

namespace Pterodactyl\Jobs\Store;

use ZipArchive;
use Illuminate\Support\Str;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Services\Store\Safe;
use Illuminate\Queue\SerializesModels;
use Pterodactyl\Models\ServerStoreInstall;
use Pterodactyl\Services\Store\MrpackIndex;
use Illuminate\Contracts\Queue\ShouldQueue;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Store\ServerProfile;
use Pterodactyl\Services\Store\StoreInstaller;
use Pterodactyl\Services\Store\Sources\Modrinth;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * Joytree: installs a Modrinth modpack (.mrpack) onto a server in the background.
 *
 * The panel downloads the pack itself, then for every mod asks the node to fetch it from the
 * address listed in the pack, and writes the pack's bundled config files ("overrides") over.
 * Progress is stored on the install record, which the server page polls.
 */
class InstallModpackJob implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $installId)
    {
        $this->queue = 'standard';
    }

    public function handle(Modrinth $modrinth, DaemonFileRepository $files, StoreInstaller $installer): void
    {
        $install = ServerStoreInstall::query()->with('server')->find($this->installId);
        if (!$install || !$install->server) {
            return;
        }

        $temp = null;
        try {
            $this->update($install, ServerStoreInstall::STATUS_RUNNING, 1, 'Downloading the modpack…');
            $server = $install->server;
            $config = config('joytree_store.modpack');

            // 1. get the pack
            $version = $modrinth->resolveVersion($install->project_id, (string) $install->version_id);
            $packFile = null;
            foreach ($version['files'] ?? [] as $file) {
                if (str_ends_with(strtolower((string) ($file['filename'] ?? '')), '.mrpack')) {
                    $packFile = $file;
                    break;
                }
            }
            if ($packFile === null || !Safe::allowedUrl((string) $packFile['url'], config('joytree_store.download_hosts'))) {
                throw new DisplayException('That version has no installable .mrpack file.');
            }
            if ((int) ($packFile['size'] ?? 0) > $config['max_pack_bytes']) {
                throw new DisplayException('That modpack file is too large.');
            }

            @mkdir(storage_path('app/tmp'), 0700, true);
            $temp = storage_path('app/tmp/store-' . Str::lower(Str::random(20)) . '.mrpack');
            $response = Http::withUserAgent(config('joytree_store.user_agent'))->timeout(600)->sink($temp)->get($packFile['url']);
            if ($response->failed() || !is_file($temp) || filesize($temp) > $config['max_pack_bytes']) {
                throw new DisplayException('The modpack could not be downloaded.');
            }

            $zip = new ZipArchive();
            if ($zip->open($temp) !== true) {
                throw new DisplayException('The modpack file is damaged.');
            }

            // 2. read and vet the index
            $indexStat = $zip->statName('modrinth.index.json');
            if ($indexStat === false || $indexStat['size'] > 8 * 1024 * 1024) {
                throw new DisplayException('The modpack has no usable modrinth.index.json.');
            }
            $index = MrpackIndex::parse($zip->getFromName('modrinth.index.json'), $config['allowed_roots'], $config['download_hosts'], $config['max_files']);

            // 3. refuse if the server cannot run it (checked again here: the server may have changed since the click)
            $profile = ServerProfile::fromServer($server);
            $compat = MrpackIndex::compatibility($index->requirements(), $profile->family, $profile->version);
            if (!$compat['ok']) {
                throw new DisplayException(implode(' ', $compat['errors']));
            }

            // 4. take out the previous version of this pack, if any
            $previous = (array) $install->files;
            if ($previous) {
                $installer->deletePaths($server, $previous);
            }

            // 5. mods and other listed files
            $total = max(1, count($index->files()));
            $made = [];
            $written = [];
            $failed = [];
            $done = 0;
            foreach ($index->files() as $entry) {
                $dir = '/' . dirname($entry['path']);
                if (!isset($made[$dir])) {
                    $installer->ensureDirectory($server, $dir);
                    $made[$dir] = true;
                }
                if ($this->pullWithRetries($files, $installer, $server, $dir, basename($entry['path']), $entry['url'], $entry['size'], (int) $config['pull_retries'])) {
                    $written[] = $entry['path'];
                } else {
                    $failed[] = $entry['path'];
                }
                if ((++$done % 3) === 0 || $done === $total) {
                    $this->update($install, ServerStoreInstall::STATUS_RUNNING, (int) min(89, 5 + 80 * $done / $total), sprintf('Downloading mods (%d/%d)…', $done, $total));
                }
            }

            // 6. the pack's own config files (server-overrides win over overrides)
            $this->update($install, ServerStoreInstall::STATUS_RUNNING, 90, 'Copying the pack\'s config files…');
            $overrideTotal = 0;
            foreach (['overrides/', 'server-overrides/'] as $prefix) {
                for ($i = 0; $i < $zip->numFiles; ++$i) {
                    $stat = $zip->statIndex($i);
                    $name = (string) $stat['name'];
                    if (!str_starts_with($name, $prefix) || str_ends_with($name, '/')) {
                        continue;
                    }
                    $relative = Safe::packPath(substr($name, strlen($prefix)), $config['allowed_roots']);
                    if ($relative === null || $stat['size'] > $config['max_override_file_bytes'] || $overrideTotal + $stat['size'] > $config['max_override_total_bytes']) {
                        continue;
                    }
                    $stream = $zip->getStream($name);
                    if ($stream === false) {
                        continue;
                    }
                    $content = stream_get_contents($stream, $config['max_override_file_bytes'] + 1);
                    fclose($stream);
                    if ($content === false || strlen($content) > $config['max_override_file_bytes']) {
                        continue;
                    }
                    $overrideTotal += strlen($content);

                    $dir = '/' . dirname($relative);
                    if (!isset($made[$dir])) {
                        $installer->ensureDirectory($server, $dir);
                        $made[$dir] = true;
                    }
                    try {
                        $files->setServer($server)->putContent('/' . $relative, $content);
                    } catch (DaemonConnectionException) {
                        $failed[] = $relative;
                    }
                }
            }
            $zip->close();

            // 7. finished
            $install->files = $written;
            $install->directory = null;
            $install->filename = null;
            $skipped = count($index->skipped());
            $notes = [];
            if ($failed) {
                $notes[] = sprintf('%d file(s) could not be downloaded.', count($failed));
            }
            if ($skipped) {
                $notes[] = sprintf('%d entr%s skipped for safety.', $skipped, $skipped === 1 ? 'y was' : 'ies were');
            }
            foreach ($compat['warnings'] as $warning) {
                $notes[] = $warning;
            }
            $status = count($written) > 0 ? ServerStoreInstall::STATUS_DONE : ServerStoreInstall::STATUS_FAILED;
            $this->update($install, $status, 100, $status === ServerStoreInstall::STATUS_DONE
                ? trim(sprintf('Installed %d files. Restart the server to load the pack. %s', count($written), implode(' ', $notes)))
                : 'No file from the modpack could be installed. ' . implode(' ', $notes));
        } catch (DisplayException $exception) {
            $this->update($install, ServerStoreInstall::STATUS_FAILED, 0, $exception->getMessage());
        } catch (\Throwable $exception) {
            report($exception);
            $this->update($install, ServerStoreInstall::STATUS_FAILED, 0, 'The installation stopped unexpectedly. See the panel logs for details.');
        } finally {
            if ($temp && is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $install = ServerStoreInstall::query()->find($this->installId);
        if ($install && $install->isBusy()) {
            $this->update($install, ServerStoreInstall::STATUS_FAILED, 0, 'The installation was interrupted. You can try again.');
        }
    }

    private function update(ServerStoreInstall $install, string $status, int $progress, ?string $message): void
    {
        $install->status = $status;
        $install->progress = $progress;
        $install->message = $message !== null ? Str::limit($message, 900) : null;
        $install->save();
    }

    /**
     * Asks the node to download one file and wait for it. A request that merely times out
     * may still have worked, so the file's size is checked before retrying.
     */
    private function pullWithRetries(DaemonFileRepository $files, StoreInstaller $installer, $server, string $dir, string $name, string $url, int $size, int $retries): bool
    {
        for ($attempt = 1; $attempt <= $retries; ++$attempt) {
            try {
                $files->setServer($server)->pull($url, $dir, ['filename' => $name, 'use_header' => false, 'foreground' => true]);

                return true;
            } catch (DaemonConnectionException) {
                sleep(2);
                if ($size > 0 && $this->hasFileOfSize($files, $server, $dir, $name, $size)) {
                    return true;
                }
                usleep(400000 * $attempt);
            }
        }

        return false;
    }

    private function hasFileOfSize(DaemonFileRepository $files, $server, string $dir, string $name, int $size): bool
    {
        try {
            foreach ($files->setServer($server)->getDirectory($dir) as $entry) {
                if (($entry['name'] ?? null) === $name && (int) ($entry['size'] ?? -1) === $size) {
                    return true;
                }
            }
        } catch (DaemonConnectionException) {
            // fall through
        }

        return false;
    }
}
