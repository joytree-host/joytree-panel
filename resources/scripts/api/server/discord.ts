import http from '@/api/http';

export interface DiscordSettings {
    /** The saved webhook with its secret part hidden, or null. The real URL is never sent to the browser. */
    webhook: string | null;
    status_enabled: boolean;
    alerts_enabled: boolean;
    show_address: boolean;
    mention_owner: boolean;
    mention_role_id: string | null;
    last_state: string | null;
    synced_at: string | null;
    last_error: string | null;
    owner_linked: boolean;
}

export interface DiscordSettingsInput {
    /** Leave out to keep the saved webhook. */
    webhook_url?: string;
    status_enabled: boolean;
    alerts_enabled: boolean;
    show_address: boolean;
    mention_owner: boolean;
    mention_role_id: string | null;
}

export const getDiscordSettings = async (uuid: string): Promise<DiscordSettings> => {
    const { data } = await http.get(`/api/client/servers/${uuid}/discord`);
    return data;
};

export const updateDiscordSettings = async (uuid: string, values: DiscordSettingsInput): Promise<DiscordSettings> => {
    const { data } = await http.put(`/api/client/servers/${uuid}/discord`, values);
    return data;
};

export const sendDiscordTest = async (uuid: string): Promise<void> => {
    await http.post(`/api/client/servers/${uuid}/discord/test`);
};

export const removeDiscord = async (uuid: string): Promise<void> => {
    await http.delete(`/api/client/servers/${uuid}/discord`);
};
