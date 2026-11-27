import http from '@/api/http';
import { ServerAppearance } from '@/api/server/getServer';

export const updateAppearance = async (
    uuid: string,
    values: { icon: string | null; accent: string | null }
): Promise<ServerAppearance> => {
    const { data } = await http.put(`/api/client/servers/${uuid}/appearance`, values);
    return data;
};

export const uploadBanner = async (uuid: string, image: Blob): Promise<ServerAppearance> => {
    const form = new FormData();
    form.append('banner', image, 'banner.jpg');
    const { data } = await http.post(`/api/client/servers/${uuid}/appearance/banner`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
    });
    return data;
};

export const deleteBanner = async (uuid: string): Promise<void> => {
    await http.delete(`/api/client/servers/${uuid}/appearance/banner`);
};
