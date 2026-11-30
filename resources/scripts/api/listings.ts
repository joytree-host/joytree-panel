import http from '@/api/http';

export type ListingType = 'bot' | 'game';
export type ListingStatus = 'pending' | 'approved' | 'rejected';

export interface ListingVideo {
    provider: 'youtube' | 'vimeo';
    id: string;
    url: string;
    embed: string;
    thumbnail: string | null;
}

export interface Listing {
    id: number;
    type: ListingType;
    name: string;
    tagline: string;
    description: string;
    category: string;
    status: ListingStatus;
    rejectReason: string | null;
    icon: string | null;
    screenshots: string[];
    /** file names, to send back as "keep" when editing */
    screenshotFiles: string[];
    video: ListingVideo | null;
    repo: string | null;
    websiteUrl: string | null;
    author: string | null;
    createdAt: string | null;
}

export interface ListingLimits {
    maxListings: number;
    maxScreenshots: number;
    autoApprove: boolean;
    categories: Record<ListingType, string[]>;
}

export interface ListingForm {
    type: ListingType;
    name: string;
    tagline: string;
    description: string;
    category: string;
    videoUrl: string;
    repo: string;
    websiteUrl: string;
    /** a new icon; required for a new listing */
    icon: File | null;
    /** new screenshots */
    screenshots: File[];
    /** file names of existing screenshots that stay (editing) */
    keepScreenshots: string[];
}

const rawToListing = (d: any): Listing => ({
    id: d.id,
    type: d.type,
    name: d.name,
    tagline: d.tagline,
    description: d.description,
    category: d.category,
    status: d.status,
    rejectReason: d.reject_reason ?? null,
    icon: d.icon ?? null,
    screenshots: d.screenshots || [],
    screenshotFiles: d.screenshot_files || [],
    video: d.video ?? null,
    repo: d.repo ?? null,
    websiteUrl: d.website_url ?? null,
    author: d.author ?? null,
    createdAt: d.created_at ?? null,
});

export const getListings = async (params: { type?: ListingType; q?: string } = {}): Promise<Listing[]> => {
    const { data } = await http.get('/api/client/store/listings', { params });

    return (data.data || []).map(rawToListing);
};

export const getMyListings = async (): Promise<{ listings: Listing[]; limits: ListingLimits }> => {
    const { data } = await http.get('/api/client/store/listings/mine');

    return {
        listings: (data.data || []).map(rawToListing),
        limits: {
            maxListings: data.limits.max_listings,
            maxScreenshots: data.limits.max_screenshots,
            autoApprove: !!data.limits.auto_approve,
            categories: data.limits.categories,
        },
    };
};

export const getListing = async (id: number | string): Promise<Listing> => {
    const { data } = await http.get(`/api/client/store/listings/${id}`);

    return rawToListing(data.data);
};

export const saveListing = async (form: ListingForm, id?: number): Promise<Listing> => {
    const body = new FormData();
    body.append('type', form.type);
    body.append('name', form.name.trim());
    body.append('tagline', form.tagline.trim());
    body.append('description', form.description.trim());
    body.append('category', form.category);
    body.append('video_url', form.videoUrl.trim());
    body.append('repo', form.repo.trim());
    body.append('website_url', form.websiteUrl.trim());
    if (form.icon) body.append('icon', form.icon);
    form.screenshots.forEach((f) => body.append('screenshots[]', f));
    form.keepScreenshots.forEach((f) => body.append('keep_screenshots[]', f));

    const { data } = await http.post(`/api/client/store/listings${id ? `/${id}` : ''}`, body, {
        headers: { 'Content-Type': 'multipart/form-data' },
    });

    return rawToListing(data.data);
};

export const deleteListing = async (id: number): Promise<void> => {
    await http.delete(`/api/client/store/listings/${id}`);
};
