import { BotHubInfo, BotRepo } from '@/api/bots';

export const PLATFORM_COLORS: Record<string, string> = {
    telegram: '#229ed9',
    whatsapp: '#25d366',
    discord: '#5865f2',
};

export const LANGUAGE_COLORS: Record<string, string> = {
    JavaScript: '#f1e05a',
    TypeScript: '#3178c6',
    Python: '#3572a5',
    Go: '#00add8',
    Java: '#b07219',
    'C#': '#178600',
    PHP: '#4f5d95',
    Ruby: '#701516',
    Rust: '#dea584',
};

export const RUNTIME_LABELS: Record<string, string> = { node: 'Node.js', python: 'Python' };

/**
 * Why a bot cannot be deployed right now, or null when it can. Written for the person looking at the card.
 */
export const deployBlocker = (repo: BotRepo, info: BotHubInfo | undefined): string | null => {
    if (!info) return 'Loading…';
    if (!info.deploy.enabled) return 'Deploying is not switched on for this panel yet.';
    if (!repo.runtime) return 'Only JavaScript, TypeScript and Python bots can be deployed for now.';
    if (!info.deploy.runtimes.includes(repo.runtime)) {
        return `${RUNTIME_LABELS[repo.runtime]} bots are not set up on this panel yet.`;
    }
    if (info.deploy.used >= info.deploy.maxPerUser) {
        return `You are using all ${info.deploy.maxPerUser} of your bot slots. Delete one to deploy another.`;
    }

    return null;
};

/** "github.com/owner/name" -> true only for a repo address someone might paste into the search box */
export const looksLikeRepoUrl = (value: string): string | null => {
    const m = value
        .trim()
        .match(/^(?:https?:\/\/)?(?:www\.)?github\.com\/([A-Za-z0-9-]+\/[A-Za-z0-9_.-]+?)(?:\.git)?\/?$/);

    return m ? m[1] : null;
};
