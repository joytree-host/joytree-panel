import React, { useEffect, useMemo, useRef, useState } from 'react';
import { useHistory, useParams } from 'react-router-dom';
import useSWR, { mutate } from 'swr';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faArrowLeft, faCamera, faCheckCircle, faPlus, faTimes } from '@fortawesome/free-solid-svg-icons';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import { httpErrorToHuman } from '@/api/http';
import { CommunityLink, Listing, ListingForm, ListingType, getMyListings, saveListing } from '@/api/listings';
import {
    COMMUNITY_TYPES,
    MAX_ICON_MB,
    MAX_SHOT_MB,
    categoryLabel,
    communityProblem,
    communityType,
    imageProblem,
    videoPreview,
} from '@/lib/listingFormat';
import ListingIcon from '@/components/store/ListingIcon';
import VideoPreview from '@/components/store/VideoPreview';
import { ListingShelfCard } from '@/components/store/ListingCard';

const input =
    'w-full rounded-lg border-2 border-gray-500 bg-gray-600 px-3 py-2.5 text-sm text-gray-100 outline-none placeholder:text-gray-400 hover:border-gray-400 focus:border-primary-500';
const label = 'mb-1 block text-xs font-semibold uppercase text-gray-300';
const hint = 'mt-1 text-2xs text-gray-300';

const empty: ListingForm = {
    type: 'bot',
    name: '',
    tagline: '',
    description: '',
    features: [],
    howTo: '',
    links: [],
    category: 'telegram',
    videoUrl: '',
    repo: '',
    websiteUrl: '',
    icon: null,
    screenshots: [],
    keepScreenshots: [],
};

const useObjectUrls = (files: File[]): string[] => {
    const urls = useMemo(() => files.map((f) => URL.createObjectURL(f)), [files]);
    useEffect(() => () => urls.forEach((u) => URL.revokeObjectURL(u)), [urls]);

    return urls;
};

export default () => {
    const history = useHistory();
    const { id } = useParams<{ id?: string }>();
    const editing = id ? Number(id) : undefined;

    const { data, error } = useSWR('store:mine', getMyListings, { revalidateOnFocus: false });
    const existing: Listing | undefined = data?.listings.find((l) => l.id === editing);

    const [form, setForm] = useState<ListingForm>(empty);
    const [loaded, setLoaded] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [done, setDone] = useState<Listing | null>(null);
    const iconInput = useRef<HTMLInputElement>(null);
    const shotInput = useRef<HTMLInputElement>(null);

    // fill the form once when editing
    useEffect(() => {
        if (loaded || !data) return;
        if (editing && existing) {
            setForm({
                type: existing.type,
                name: existing.name,
                tagline: existing.tagline,
                description: existing.description,
                features: existing.features,
                howTo: existing.howTo ?? '',
                links: existing.links,
                category: existing.category,
                videoUrl: existing.video?.url ?? '',
                repo: existing.repo ?? '',
                websiteUrl: existing.websiteUrl ?? '',
                icon: null,
                screenshots: [],
                keepScreenshots: existing.screenshotFiles,
            });
        }
        setLoaded(true);
    }, [data, existing, editing, loaded]);

    const set = <K extends keyof ListingForm>(key: K, value: ListingForm[K]) =>
        setForm((f) => ({ ...f, [key]: value }));

    const iconFiles = useMemo(() => (form.icon ? [form.icon] : []), [form.icon]);
    const [iconUrl] = useObjectUrls(iconFiles);
    const shotUrls = useObjectUrls(form.screenshots);
    const video = videoPreview(form.videoUrl);

    if (error) {
        return (
            <PageContentBlock title={'Publish'}>
                <p role={'alert'} className={'mt-6 text-red-400'}>
                    {httpErrorToHuman(error)}
                </p>
            </PageContentBlock>
        );
    }
    if (!data || !loaded) {
        return (
            <PageContentBlock title={'Publish'}>
                <Spinner size={'large'} centered />
            </PageContentBlock>
        );
    }

    const { limits } = data;
    const categories = limits.categories[form.type];
    const keptUrls = existing
        ? existing.screenshots.filter((_, i) => form.keepScreenshots.includes(existing.screenshotFiles[i]))
        : [];
    const shotCount = form.keepScreenshots.length + form.screenshots.length;
    const atLimit = !editing && data.listings.length >= limits.maxListings;

    const pickIcon = (file?: File) => {
        if (!file) return;
        const p = imageProblem(file, MAX_ICON_MB);
        setProblem(p);
        if (!p) set('icon', file);
    };

    const addShots = (files: FileList | null) => {
        if (!files) return;
        const room = limits.maxScreenshots - shotCount;
        const accepted: File[] = [];
        let message: string | null = null;
        Array.from(files).forEach((f) => {
            const p = imageProblem(f, MAX_SHOT_MB);
            if (p) message = p;
            else if (accepted.length < room) accepted.push(f);
            else message = `You can add up to ${limits.maxScreenshots} screenshots.`;
        });
        setProblem(message);
        if (accepted.length) set('screenshots', [...form.screenshots, ...accepted]);
    };

    const switchType = (type: ListingType) => {
        setForm((f) => ({ ...f, type, category: limits.categories[type][0], repo: type === 'game' ? '' : f.repo }));
    };

    const missing = ((): string | null => {
        if (form.name.trim().length < 2) return 'Give it a name.';
        if (form.tagline.trim().length < 3) return 'Add a short tagline.';
        if (form.description.trim().length < 10) return 'Describe it in a few words (at least 10 characters).';
        if (!form.icon && !existing?.icon) return 'Add an icon.';
        if (form.repo.trim() === '' && form.websiteUrl.trim() === '') return 'Add a GitHub repository or a website.';
        if (form.videoUrl.trim() !== '' && !video) return 'The video must be a YouTube or Vimeo link.';
        if (form.links.some((l) => l.url.trim() !== '' && communityProblem(l.type, l.url) !== null))
            return 'Check the community links.';

        return null;
    })();

    const submit = () => {
        if (missing || busy) return;
        setBusy(true);
        setProblem(null);
        saveListing(form, editing)
            .then((saved) => {
                mutate('store:mine');
                mutate('store:community');
                setDone(saved);
            })
            .catch((e) => setProblem(httpErrorToHuman(e)))
            .then(() => setBusy(false));
    };

    if (done) {
        return (
            <PageContentBlock title={'Published'}>
                <div className={'mx-auto mt-10 max-w-md text-center'}>
                    <FontAwesomeIcon icon={faCheckCircle} className={'text-5xl text-primary-400'} />
                    <h1 className={'mt-4 font-header text-3xl font-medium text-gray-50'}>
                        {done.status === 'approved' ? 'It is live!' : 'Sent for review'}
                    </h1>
                    <p className={'mt-2 text-gray-200'}>
                        {done.status === 'approved'
                            ? `${done.name} is now in the store.`
                            : `${done.name} will show in the store as soon as an admin has looked at it. You can follow it under My listings.`}
                    </p>
                    <div className={'mt-6 flex flex-col gap-3'}>
                        <button
                            type={'button'}
                            onClick={() => history.push(`/store/community/${done.id}`)}
                            className={
                                'rounded-full bg-primary-500 py-3 font-medium text-primary-50 hover:bg-primary-400'
                            }
                        >
                            See the page
                        </button>
                        <button
                            type={'button'}
                            onClick={() => history.push('/store/mine')}
                            className={'rounded-full border border-gray-400 py-3 text-gray-100 hover:bg-gray-600'}
                        >
                            My listings
                        </button>
                    </div>
                </div>
            </PageContentBlock>
        );
    }

    const previewListing: Listing = {
        id: 0,
        type: form.type,
        name: form.name.trim() || 'Your name',
        tagline: form.tagline,
        description: '',
        features: [],
        howTo: null,
        links: [],
        category: form.category,
        status: 'pending',
        rejectReason: null,
        icon: iconUrl ?? existing?.icon ?? null,
        screenshots: [],
        screenshotFiles: [],
        video: null,
        repo: null,
        websiteUrl: null,
        author: 'you',
        createdAt: null,
    };

    return (
        <PageContentBlock title={editing ? 'Edit listing' : 'Publish'}>
            <div className={'mx-auto max-w-2xl'}>
                <button
                    type={'button'}
                    onClick={() => history.push('/store')}
                    aria-label={'Back to the store'}
                    className={
                        '-ml-2 flex h-10 w-10 items-center justify-center rounded-full text-gray-100 hover:bg-gray-600'
                    }
                >
                    <FontAwesomeIcon icon={faArrowLeft} />
                </button>
                <h1 className={'mt-2 font-header text-3xl font-medium text-gray-50'}>
                    {editing ? 'Edit your listing' : 'Publish in the store'}
                </h1>
                <p className={'mt-1 text-sm text-gray-300'}>
                    {limits.autoApprove
                        ? 'Your listing goes live as soon as you send it.'
                        : 'An admin looks at every listing before it is shown. Changing a live listing sends it for review again.'}
                </p>

                {atLimit && (
                    <p
                        role={'alert'}
                        className={'mt-4 rounded-xl border border-red-500 bg-gray-700 p-3 text-sm text-red-400'}
                    >
                        You already have {data.listings.length} of {limits.maxListings} listings. Delete one to publish
                        another.
                    </p>
                )}

                {/* type */}
                <div
                    className={'mt-6 grid grid-cols-2 gap-3'}
                    role={'radiogroup'}
                    aria-label={'What are you publishing?'}
                >
                    {(['bot', 'game'] as ListingType[]).map((t) => (
                        <button
                            key={t}
                            type={'button'}
                            role={'radio'}
                            aria-checked={form.type === t}
                            onClick={() => switchType(t)}
                            className={`rounded-2xl border-2 p-4 text-left transition-colors ${
                                form.type === t
                                    ? 'border-primary-500 bg-gray-600'
                                    : 'border-gray-500 bg-gray-700 hover:border-gray-400'
                            }`}
                        >
                            <p className={'font-medium text-gray-50'}>{t === 'bot' ? 'A bot' : 'A game'}</p>
                            <p className={'text-xs text-gray-300'}>
                                {t === 'bot'
                                    ? 'Telegram, WhatsApp, Discord… people can deploy it'
                                    : 'A server or game people can visit'}
                            </p>
                        </button>
                    ))}
                </div>

                {/* icon + name */}
                <div className={'mt-6 flex items-start gap-4'}>
                    <div className={'flex-none'}>
                        <button
                            type={'button'}
                            onClick={() => iconInput.current?.click()}
                            aria-label={'Choose an icon'}
                            className={'relative block'}
                        >
                            <ListingIcon listing={previewListing} size={6} />
                            <span
                                className={
                                    'absolute -bottom-2 -right-2 flex h-9 w-9 items-center justify-center rounded-full bg-primary-500 text-primary-50 shadow'
                                }
                            >
                                <FontAwesomeIcon icon={faCamera} />
                            </span>
                        </button>
                        <input
                            ref={iconInput}
                            type={'file'}
                            accept={'image/png,image/jpeg,image/webp'}
                            hidden
                            onChange={(e) => {
                                pickIcon(e.target.files?.[0]);
                                e.target.value = '';
                            }}
                        />
                    </div>
                    <div className={'min-w-0 flex-1'}>
                        <label htmlFor={'l-name'} className={label}>
                            Name
                        </label>
                        <input
                            id={'l-name'}
                            className={input}
                            value={form.name}
                            maxLength={60}
                            onChange={(e) => set('name', e.target.value)}
                            placeholder={'e.g. Beat Bot'}
                        />
                        <p className={hint}>
                            Icon: square, PNG, JPG or WebP, up to {MAX_ICON_MB} MB. It is cropped to a square.
                        </p>
                    </div>
                </div>

                <div className={'mt-5'}>
                    <label htmlFor={'l-tag'} className={label}>
                        Tagline
                    </label>
                    <input
                        id={'l-tag'}
                        className={input}
                        value={form.tagline}
                        maxLength={100}
                        onChange={(e) => set('tagline', e.target.value)}
                        placeholder={'One line that says what it does'}
                    />
                    <p className={hint}>{form.tagline.length}/100</p>
                </div>

                <div className={'mt-5'}>
                    <span className={label}>Category</span>
                    <div className={'flex flex-wrap gap-2'}>
                        {categories.map((c) => (
                            <button
                                key={c}
                                type={'button'}
                                aria-pressed={form.category === c}
                                onClick={() => set('category', c)}
                                className={`rounded-full border px-4 py-1.5 text-sm ${
                                    form.category === c
                                        ? 'border-primary-500 bg-primary-500 text-primary-50'
                                        : 'border-gray-500 bg-gray-700 text-gray-200 hover:border-gray-400'
                                }`}
                            >
                                {categoryLabel(form.type, c)}
                            </button>
                        ))}
                    </div>
                </div>

                <div className={'mt-5'}>
                    <label htmlFor={'l-desc'} className={label}>
                        Description
                    </label>
                    <textarea
                        id={'l-desc'}
                        className={`${input} min-h-[9rem]`}
                        value={form.description}
                        maxLength={4000}
                        onChange={(e) => set('description', e.target.value)}
                        placeholder={'What it does, how to use it, what makes it special'}
                    />
                    <p className={hint}>{form.description.length}/4000 · plain text only</p>
                </div>

                {/* features */}
                <div className={'mt-6'}>
                    <span className={label}>Key features (optional, up to 10)</span>
                    <div className={'space-y-2'}>
                        {form.features.map((f, i) => (
                            <div key={i} className={'flex gap-2'}>
                                <input
                                    className={input}
                                    value={f}
                                    maxLength={80}
                                    aria-label={`Feature ${i + 1}`}
                                    onChange={(e) =>
                                        set(
                                            'features',
                                            form.features.map((x, j) => (j === i ? e.target.value : x))
                                        )
                                    }
                                    placeholder={'e.g. Plays music from YouTube'}
                                />
                                <button
                                    type={'button'}
                                    aria-label={`Remove feature ${i + 1}`}
                                    onClick={() =>
                                        set(
                                            'features',
                                            form.features.filter((_, j) => j !== i)
                                        )
                                    }
                                    className={
                                        'flex h-11 w-11 flex-none items-center justify-center rounded-lg bg-gray-600 text-gray-200 hover:bg-gray-500'
                                    }
                                >
                                    <FontAwesomeIcon icon={faTimes} />
                                </button>
                            </div>
                        ))}
                    </div>
                    {form.features.length < 10 && (
                        <button
                            type={'button'}
                            onClick={() => set('features', [...form.features, ''])}
                            className={
                                'mt-2 rounded-full border border-gray-400 px-4 py-1.5 text-sm text-gray-100 hover:bg-gray-600'
                            }
                        >
                            <FontAwesomeIcon icon={faPlus} className={'mr-2'} />
                            Add a feature
                        </button>
                    )}
                </div>

                {/* how to */}
                <div className={'mt-5'}>
                    <label htmlFor={'l-how'} className={label}>
                        {form.type === 'bot' ? 'How to use it (optional)' : 'How to join (optional)'}
                    </label>
                    <textarea
                        id={'l-how'}
                        className={`${input} min-h-[6rem]`}
                        value={form.howTo}
                        maxLength={2000}
                        onChange={(e) => set('howTo', e.target.value)}
                        placeholder={
                            form.type === 'bot'
                                ? 'Steps to add it to a chat, commands to try…'
                                : 'Server address, version, rules, how to get started…'
                        }
                    />
                    <p className={hint}>{form.howTo.length}/2000 · plain text only</p>
                </div>

                {/* community links */}
                <div className={'mt-5'}>
                    <span className={label}>Community links (optional, up to 8)</span>
                    <div className={'space-y-3'}>
                        {form.links.map((l, i) => {
                            const bad = communityProblem(l.type, l.url);
                            const update = (patch: Partial<CommunityLink>) =>
                                set(
                                    'links',
                                    form.links.map((x, j) => (j === i ? { ...x, ...patch } : x))
                                );

                            return (
                                <div key={i}>
                                    <div className={'flex gap-2'}>
                                        <select
                                            aria-label={`Link ${i + 1} type`}
                                            className={`${input} !w-36 flex-none`}
                                            value={l.type}
                                            onChange={(e) => update({ type: e.target.value as CommunityLink['type'] })}
                                        >
                                            {COMMUNITY_TYPES.map((t) => (
                                                <option key={t.id} value={t.id}>
                                                    {t.label}
                                                </option>
                                            ))}
                                        </select>
                                        <input
                                            className={input}
                                            value={l.url}
                                            aria-label={`Link ${i + 1} address`}
                                            inputMode={'url'}
                                            onChange={(e) => update({ url: e.target.value })}
                                            placeholder={communityType(l.type).placeholder}
                                        />
                                        <button
                                            type={'button'}
                                            aria-label={`Remove link ${i + 1}`}
                                            onClick={() =>
                                                set(
                                                    'links',
                                                    form.links.filter((_, j) => j !== i)
                                                )
                                            }
                                            className={
                                                'flex h-11 w-11 flex-none items-center justify-center rounded-lg bg-gray-600 text-gray-200 hover:bg-gray-500'
                                            }
                                        >
                                            <FontAwesomeIcon icon={faTimes} />
                                        </button>
                                    </div>
                                    {bad && <p className={'mt-1 text-xs text-red-400'}>{bad}</p>}
                                </div>
                            );
                        })}
                    </div>
                    {form.links.length < 8 && (
                        <button
                            type={'button'}
                            onClick={() => set('links', [...form.links, { type: 'discord', url: '' }])}
                            className={
                                'mt-2 rounded-full border border-gray-400 px-4 py-1.5 text-sm text-gray-100 hover:bg-gray-600'
                            }
                        >
                            <FontAwesomeIcon icon={faPlus} className={'mr-2'} />
                            Add a link
                        </button>
                    )}
                    <p className={hint}>Discord server, Telegram group, WhatsApp channel, YouTube channel and more.</p>
                </div>

                {/* screenshots */}
                <div className={'mt-6'}>
                    <span className={label}>
                        Pictures of it in use ({shotCount}/{limits.maxScreenshots})
                    </span>
                    <div className={'flex gap-3 overflow-x-auto pb-2'} style={{ scrollbarWidth: 'none' }}>
                        {keptUrls.map((src, i) => (
                            <div key={src} className={'relative flex-none'}>
                                <img src={src} alt={`Screenshot ${i + 1}`} className={'h-32 rounded-xl object-cover'} />
                                <button
                                    type={'button'}
                                    aria-label={'Remove this picture'}
                                    onClick={() =>
                                        set(
                                            'keepScreenshots',
                                            form.keepScreenshots.filter(
                                                (f) =>
                                                    f !== existing!.screenshotFiles[existing!.screenshots.indexOf(src)]
                                            )
                                        )
                                    }
                                    className={
                                        'absolute right-1 top-1 flex h-7 w-7 items-center justify-center rounded-full bg-black/70 text-white'
                                    }
                                >
                                    <FontAwesomeIcon icon={faTimes} />
                                </button>
                            </div>
                        ))}
                        {shotUrls.map((src, i) => (
                            <div key={src} className={'relative flex-none'}>
                                <img
                                    src={src}
                                    alt={`New screenshot ${i + 1}`}
                                    className={'h-32 rounded-xl object-cover'}
                                />
                                <button
                                    type={'button'}
                                    aria-label={'Remove this picture'}
                                    onClick={() =>
                                        set(
                                            'screenshots',
                                            form.screenshots.filter((_, j) => j !== i)
                                        )
                                    }
                                    className={
                                        'absolute right-1 top-1 flex h-7 w-7 items-center justify-center rounded-full bg-black/70 text-white'
                                    }
                                >
                                    <FontAwesomeIcon icon={faTimes} />
                                </button>
                            </div>
                        ))}
                        {shotCount < limits.maxScreenshots && (
                            <button
                                type={'button'}
                                onClick={() => shotInput.current?.click()}
                                className={
                                    'flex h-32 w-28 flex-none flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-gray-400 text-sm text-gray-200 hover:bg-gray-700'
                                }
                            >
                                <FontAwesomeIcon icon={faPlus} />
                                Add
                            </button>
                        )}
                    </div>
                    <input
                        ref={shotInput}
                        type={'file'}
                        accept={'image/png,image/jpeg,image/webp'}
                        multiple
                        hidden
                        onChange={(e) => {
                            addShots(e.target.files);
                            e.target.value = '';
                        }}
                    />
                    <p className={hint}>PNG, JPG or WebP, up to {MAX_SHOT_MB} MB each.</p>
                </div>

                {/* video */}
                <div className={'mt-5'}>
                    <label htmlFor={'l-video'} className={label}>
                        Video link (optional)
                    </label>
                    <input
                        id={'l-video'}
                        className={input}
                        value={form.videoUrl}
                        onChange={(e) => set('videoUrl', e.target.value)}
                        placeholder={'https://www.youtube.com/watch?v=…'}
                        inputMode={'url'}
                    />
                    <p className={hint}>YouTube or Vimeo. It shows as a preview people can play on the page.</p>
                    {form.videoUrl.trim() !== '' && !video && (
                        <p className={'mt-1 text-xs text-red-400'}>That is not a YouTube or Vimeo link.</p>
                    )}
                    {video && (
                        <VideoPreview
                            className={'mt-3 max-w-sm'}
                            video={{
                                provider: video.provider,
                                thumbnail: video.thumbnail,
                                embed:
                                    video.provider === 'youtube'
                                        ? `https://www.youtube-nocookie.com/embed/${video.id}`
                                        : `https://player.vimeo.com/video/${video.id}`,
                            }}
                        />
                    )}
                </div>

                {/* links */}
                {form.type === 'bot' && (
                    <div className={'mt-5'}>
                        <label htmlFor={'l-repo'} className={label}>
                            GitHub repository
                        </label>
                        <input
                            id={'l-repo'}
                            className={input}
                            value={form.repo}
                            onChange={(e) => set('repo', e.target.value)}
                            placeholder={'github.com/you/your-bot'}
                            inputMode={'url'}
                        />
                        <p className={hint}>
                            Lets people deploy your bot in one tap (JavaScript, TypeScript or Python bots).
                        </p>
                    </div>
                )}
                <div className={'mt-5'}>
                    <label htmlFor={'l-site'} className={label}>
                        Website {form.type === 'bot' ? '(optional)' : ''}
                    </label>
                    <input
                        id={'l-site'}
                        className={input}
                        value={form.websiteUrl}
                        onChange={(e) => set('websiteUrl', e.target.value)}
                        placeholder={'https://…'}
                        inputMode={'url'}
                    />
                    <p className={hint}>
                        {form.type === 'game'
                            ? 'Where people join or learn about your game.'
                            : 'Your bot’s page, if it has one.'}
                    </p>
                </div>

                {/* preview */}
                <h2 className={'mb-3 mt-8 font-header text-lg font-medium text-gray-50'}>How it will look</h2>
                <div className={'rounded-2xl bg-gray-700 p-4'}>
                    <ListingShelfCard listing={previewListing} onOpen={() => undefined} />
                </div>

                {problem && (
                    <p
                        role={'alert'}
                        className={'mt-4 rounded-xl border border-red-500 bg-gray-700 p-3 text-sm text-red-400'}
                    >
                        {problem}
                    </p>
                )}
                <button
                    type={'button'}
                    onClick={submit}
                    disabled={busy || missing !== null || atLimit}
                    className={
                        'mt-6 w-full rounded-full bg-primary-500 py-3.5 text-base font-medium text-primary-50 shadow transition-colors hover:bg-primary-400 disabled:cursor-not-allowed disabled:opacity-50'
                    }
                >
                    {busy ? 'Sending…' : editing ? 'Save changes' : limits.autoApprove ? 'Publish' : 'Send for review'}
                </button>
                {missing && <p className={'mt-2 text-center text-sm text-gray-300'}>{missing}</p>}
                <p className={'mb-4 mt-4 text-center text-2xs text-gray-400'}>
                    Only publish things you made or have the right to share. Admins can remove any listing.
                </p>
            </div>
        </PageContentBlock>
    );
};
