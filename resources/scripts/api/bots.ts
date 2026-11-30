import http from '@/api/http';

export type BotPlatformId = 'telegram' | 'whatsapp' | 'discord';
export type BotRuntime = 'node' | 'python';
export type BotSort = 'best' | 'stars' | 'updated';

export interface BotRepo {
    fullName: string;
    name: string;
    owner: string;
    ownerAvatar: string | null;
    description: string;
    stars: number;
    forks: number;
    language: string | null;
    topics: string[];
    platforms: BotPlatformId[];
    updatedAt: string | null;
    url: string;
    defaultBranch: string;
    license: string | null;
    sizeKb: number;
    runtime: BotRuntime | null;
}

export interface BotHubInfo {
    platforms: { id: BotPlatformId; label: string; topic: string }[];
    languages: string[];
    deploy: {
        enabled: boolean;
        runtimes: BotRuntime[];
        envRuntimes: BotRuntime[];
        limits: { memory: number; disk: number; cpu: number } | null;
        maxPerUser: number;
        used: number;
        price: number;
    };
}

export interface BotSearchResult {
    results: BotRepo[];
    total: number;
    page: number;
    pages: number;
    /** one of the three platform searches failed, so the list may be incomplete */
    partial: boolean;
}

export interface BotSearchParams {
    q: string;
    platform: 'all' | BotPlatformId;
    language: string;
    sort: BotSort;
    page: number;
}

export interface DeployPayload {
    repo: string;
    name?: string;
    branch?: string;
    main?: string;
    env?: Record<string, string>;
}

const rawToRepo = (d: any): BotRepo => ({
    fullName: d.full_name,
    name: d.name,
    owner: d.owner,
    ownerAvatar: d.owner_avatar,
    description: d.description || '',
    stars: d.stars || 0,
    forks: d.forks || 0,
    language: d.language,
    topics: d.topics || [],
    platforms: d.platforms || [],
    updatedAt: d.updated_at,
    url: d.url,
    defaultBranch: d.default_branch,
    license: d.license,
    sizeKb: d.size_kb || 0,
    runtime: d.runtime,
});

export const getBotHub = async (): Promise<BotHubInfo> => {
    const { data } = await http.get('/api/client/bots');

    return {
        platforms: data.platforms,
        languages: data.languages,
        deploy: {
            enabled: !!data.deploy.enabled,
            runtimes: data.deploy.runtimes || [],
            envRuntimes: data.deploy.env_runtimes || [],
            limits: data.deploy.limits,
            maxPerUser: data.deploy.max_per_user,
            used: data.deploy.used,
            price: data.deploy.price ?? 0,
        },
    };
};

export const searchBots = async (p: BotSearchParams): Promise<BotSearchResult> => {
    const { data } = await http.get('/api/client/bots/search', {
        params: {
            q: p.q || undefined,
            platform: p.platform,
            language: p.language || undefined,
            sort: p.sort,
            page: p.page,
        },
    });

    return {
        results: (data.results || []).map(rawToRepo),
        total: data.total,
        page: data.page,
        pages: data.pages,
        partial: !!data.partial,
    };
};

export const deployBot = async (
    payload: DeployPayload
): Promise<{ identifier: string; name: string; balance: number }> => {
    const { data } = await http.post('/api/client/bots/deploy', payload);

    return { identifier: data.identifier, name: data.name, balance: data.balance };
};

export const getBotRepo = async (fullName: string): Promise<BotRepo> => {
    const { data } = await http.get('/api/client/bots/repo', { params: { name: fullName } });

    return rawToRepo(data);
};
