import http from '@/api/http';

export interface DiscordAccount {
    linked: true;
    discord_id: string;
    username: string;
    avatar: string | null;
    linked_at: string | null;
}

export interface DiscordAccountState {
    /** False when an administrator has not added the Discord application keys yet. */
    configured: boolean;
    account: DiscordAccount | null;
}

export const getDiscordAccount = async (): Promise<DiscordAccountState> => {
    const { data } = await http.get('/api/client/account/discord');
    return data;
};

/** Returns the Discord page the browser has to be sent to. */
export const startDiscordLink = async (): Promise<string> => {
    const { data } = await http.post('/api/client/account/discord/link');
    return data.url;
};

export const unlinkDiscord = async (): Promise<void> => {
    await http.delete('/api/client/account/discord');
};
