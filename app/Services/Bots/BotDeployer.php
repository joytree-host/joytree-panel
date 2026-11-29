<?php

namespace Pterodactyl\Services\Bots;

use Illuminate\Support\Str;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Service\Coins\InsufficientCoinsException;
use Pterodactyl\Models\Objects\DeploymentObject;
use Pterodactyl\Services\Coins\ServerCharge;
use Pterodactyl\Services\Servers\ServerCreationService;
use Pterodactyl\Exceptions\Service\Deployment\NoViableNodeException;
use Pterodactyl\Exceptions\Service\Deployment\NoViableAllocationException;

/**
 * Joytree Bot Hub: creates a server for a bot that lives in a public GitHub repository.
 *
 * The browser only ever sends "owner/name" plus a few plain options. The repository is looked up again on GitHub, the
 * clone address is rebuilt from it, and the egg and limits come from the panel's configuration, never from the request.
 */
class BotDeployer
{
    public const EXTERNAL_ID_PREFIX = 'bothub-';

    public function __construct(private BotHub $hub, private ServerCreationService $creation, private ServerCharge $charge)
    {
    }

    /** What deploying a bot costs, in coins. 0 makes it free. */
    public static function price(): int
    {
        return max(0, (int) config('joytree_bots.deploy.price'));
    }

    public static function enabled(): bool
    {
        return BotHub::enabled() && (bool) config('joytree_bots.deploy.enabled');
    }

    /** Runtime keys that have an egg configured. */
    public static function readyRuntimes(): array
    {
        $ready = [];
        foreach ((array) config('joytree_bots.deploy.runtimes') as $key => $runtime) {
            if (!empty($runtime['egg'])) {
                $ready[] = $key;
            }
        }

        return $ready;
    }

    public static function countFor(User $user): int
    {
        return Server::query()->where('owner_id', $user->id)->where('external_id', 'like', self::EXTERNAL_ID_PREFIX . '%')->count();
    }

    /**
     * @param array<string, mixed> $input
     *
     * @throws DisplayException with a message that is safe to show
     */
    public function deploy(User $user, array $input): Server
    {
        if (!self::enabled()) {
            throw new DisplayException('Deploying bots is not turned on for this panel.');
        }

        try {
            $in = DeployInput::validate($input);
        } catch (\InvalidArgumentException $e) {
            throw new DisplayException($e->getMessage());
        }

        $cfg = (array) config('joytree_bots.deploy');

        // one deployment at a time per person, so double clicks and parallel requests cannot beat the limit below
        $lock = Cache::lock('joytree_bots:deploy:' . $user->id, 120);
        if (!$lock->get()) {
            throw new DisplayException('A deployment is already in progress. Give it a minute.');
        }

        try {
            $user->refresh();
            if ($user->coins < self::price()) {
                throw new InsufficientCoinsException((int) $user->coins, self::price());
            }

            if (self::countFor($user) >= (int) $cfg['max_per_user']) {
                throw new DisplayException('You already have ' . (int) $cfg['max_per_user'] . ' bots deployed from the Hub. Delete one to deploy another.');
            }

            try {
                $repo = $this->hub->search()->repo($in['full_name']);
            } catch (BotHubException $e) {
                throw new DisplayException($e->getMessage());
            }

            if ($repo['archived']) {
                throw new DisplayException('That repository is archived and no longer maintained.');
            }
            if ($repo['size_kb'] > (int) $cfg['max_repo_kb']) {
                throw new DisplayException('That repository is too large to deploy here.');
            }
            if ($repo['runtime'] === null) {
                throw new DisplayException('Only JavaScript, TypeScript and Python bots can be deployed right now.' . ($repo['language'] ? ' This one is written in ' . $repo['language'] . '.' : ''));
            }

            $runtime = $cfg['runtimes'][$repo['runtime']] ?? null;
            $egg = $runtime && !empty($runtime['egg']) ? Egg::query()->with('variables')->find($runtime['egg']) : null;
            if (!$runtime || !$egg) {
                throw new DisplayException('The ' . ($runtime['label'] ?? $repo['runtime']) . ' bot runtime has not been set up by the administrator yet.');
            }

            $defaults = [];
            foreach ($egg->variables as $variable) {
                $defaults[$variable->env_variable] = (string) ($variable->default_value ?? '');
            }
            try {
                $environment = BotEnvironment::build($defaults, $runtime, $repo, $in);
            } catch (\InvalidArgumentException $e) {
                throw new DisplayException($e->getMessage());
            }

            $limits = (array) $cfg['limits'];
            $images = array_values($egg->docker_images ?? []);

            try {
                // Paid for with coins like every other server: charged first, refunded if the server cannot be made.
                return $this->charge->run($user, self::price(), 'Bot: ' . $in['name'] . ' (' . $repo['full_name'] . ')', fn () => $this->creation->handle([
                    'external_id' => self::EXTERNAL_ID_PREFIX . Str::lower(Str::random(20)),
                    'name' => $in['name'],
                    'description' => 'Bot from GitHub: ' . $repo['full_name'],
                    'owner_id' => $user->id,
                    'egg_id' => $egg->id,
                    'image' => $images[0] ?? $egg->docker_image,
                    'startup' => $egg->startup,
                    'environment' => $environment,
                    'memory' => (int) $limits['memory'],
                    'swap' => (int) $limits['swap'],
                    'disk' => (int) $limits['disk'],
                    'io' => (int) $limits['io'],
                    'cpu' => (int) $limits['cpu'],
                    'threads' => null,
                    'skip_scripts' => false,
                    'oom_disabled' => false,
                    'database_limit' => 0,
                    'allocation_limit' => 0,
                    'backup_limit' => (int) $cfg['backups'],
                    'start_on_completion' => true,
                ], (new DeploymentObject())->setLocations($cfg['locations'] ?? [])->setDedicated(false)->setPorts([])));
            } catch (NoViableNodeException|NoViableAllocationException) {
                throw new DisplayException('There is no free capacity for a new bot right now. Please try again later.' . (self::price() > 0 ? ' Your coins were refunded.' : ''));
            }
        } finally {
            $lock->release();
        }
    }
}
