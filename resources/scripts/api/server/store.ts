import http from '@/api/http';

export type StoreType = 'plugin' | 'mod' | 'modpack' | 'datapack';
export type StoreSource = 'modrinth' | 'spigot';
export type StoreSort = 'relevance' | 'downloads' | 'follows' | 'newest' | 'updated';

export interface StoreProfile {
    family: string;
    version: string | null;
    minecraft: boolean;
    supports: StoreType[];
}

export interface StoreItem {
    source: StoreSource;
    id: string;
    slug: string;
    type: StoreType;
    title: string;
    description: string;
    iconUrl: string | null;
    author: string | null;
    downloads: number;
    likes: number;
    categories: string[];
    gameVersions: string[];
    updatedAt: string | null;
    url: string;
    installable: boolean;
    reason: string | null;
}

export interface StoreResults {
    results: StoreItem[];
    total: number;
    page: number;
    pages: number;
}

export interface StoreVersion {
    id: string;
    name: string;
    versionNumber: string;
    channel: 'release' | 'beta' | 'alpha';
    gameVersions: string[];
    loaders: string[];
    publishedAt: string | null;
    downloads: number;
    size: number;
    filename: string | null;
    dependencies: number;
    installable: boolean;
}

export interface ModpackCheck {
    ok: boolean;
    errors: string[];
    warnings: string[];
    requirements: { minecraft: string | null; loader: string | null; loader_version: string | null };
}

export interface StoreInstall {
    id: number;
    source: StoreSource;
    type: StoreType;
    projectId: string;
    versionId: string | null;
    title: string;
    versionName: string | null;
    iconUrl: string | null;
    projectUrl: string | null;
    directory: string | null;
    filename: string | null;
    fileCount: number;
    status: 'pending' | 'running' | 'done' | 'failed';
    progress: number;
    message: string | null;
    installedAt: string | null;
    /** null when the panel could not check the server's files */
    present: boolean | null;
}

const rawToItem = (d: any): StoreItem => ({
    source: d.source,
    id: String(d.id),
    slug: d.slug,
    type: d.type,
    title: d.title,
    description: d.description || '',
    iconUrl: d.icon_url,
    author: d.author,
    downloads: d.downloads,
    likes: d.likes,
    categories: d.categories || [],
    gameVersions: d.game_versions || [],
    updatedAt: d.updated_at,
    url: d.url,
    installable: d.installable,
    reason: d.reason,
});

const rawToVersion = (d: any): StoreVersion => ({
    id: String(d.id),
    name: d.name,
    versionNumber: d.version_number,
    channel: d.channel,
    gameVersions: d.game_versions || [],
    loaders: d.loaders || [],
    publishedAt: d.published_at,
    downloads: d.downloads,
    size: d.size,
    filename: d.filename,
    dependencies: d.dependencies,
    installable: d.installable,
});

export const rawToInstall = (d: any): StoreInstall => ({
    id: d.id,
    source: d.source,
    type: d.type,
    projectId: d.project_id,
    versionId: d.version_id,
    title: d.title,
    versionName: d.version_name,
    iconUrl: d.icon_url,
    projectUrl: d.project_url,
    directory: d.directory,
    filename: d.filename,
    fileCount: d.file_count,
    status: d.status,
    progress: d.progress,
    message: d.message,
    installedAt: d.installed_at,
    present: d.present === undefined ? null : d.present,
});

const base = (uuid: string) => `/api/client/servers/${uuid}/store`;

export const getStoreProfile = async (uuid: string): Promise<StoreProfile> => {
    const { data } = await http.get(`${base(uuid)}/profile`);
    return data.attributes;
};

export interface SearchParams {
    source: StoreSource;
    type: StoreType;
    q: string;
    sort: StoreSort;
    version: string;
    page: number;
}

export const searchStore = async (uuid: string, p: SearchParams): Promise<StoreResults> => {
    const { data } = await http.get(`${base(uuid)}/search`, {
        params: {
            source: p.source,
            type: p.type,
            q: p.q || undefined,
            sort: p.sort,
            version: p.version || undefined,
            page: p.page,
        },
    });
    return { results: data.results.map(rawToItem), total: data.total, page: data.page, pages: data.pages };
};

export const getStoreVersions = async (
    uuid: string,
    item: Pick<StoreItem, 'source' | 'id' | 'type'>,
    gameVersion: string
): Promise<{ versions: StoreVersion[]; modpack: ModpackCheck | null }> => {
    const { data } = await http.get(`${base(uuid)}/versions`, {
        params: { source: item.source, type: item.type, id: item.id, version: gameVersion || undefined },
    });
    return { versions: data.versions.map(rawToVersion), modpack: data.modpack };
};

export const getInstalled = async (uuid: string): Promise<StoreInstall[]> => {
    const { data } = await http.get(`${base(uuid)}/installed`);
    return data.installs.map(rawToInstall);
};

export interface InstallResult {
    install: StoreInstall;
    dependencies: string[];
    replaced: boolean;
    warnings: string[];
}

export const installItem = async (
    uuid: string,
    item: Pick<StoreItem, 'source' | 'id' | 'type'>,
    versionId: string
): Promise<InstallResult> => {
    const { data } = await http.post(`${base(uuid)}/install`, {
        source: item.source,
        type: item.type,
        id: item.id,
        version_id: versionId,
    });
    return {
        install: rawToInstall(data.attributes),
        dependencies: data.dependencies || [],
        replaced: !!data.replaced,
        warnings: data.warnings || [],
    };
};

export const uninstallItem = async (uuid: string, installId: number): Promise<void> => {
    await http.delete(`${base(uuid)}/installed/${installId}`);
};
