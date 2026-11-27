import React, { useRef, useState } from 'react';
import { Actions, useStoreActions } from 'easy-peasy';
import tw from 'twin.macro';
import { ApplicationStore } from '@/state';
import { ServerContext } from '@/state/server';
import TitledGreyBox from '@/components/elements/TitledGreyBox';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import Label from '@/components/elements/Label';
import { Button } from '@/components/elements/button/index';
import { httpErrorToHuman } from '@/api/http';
import { deleteBanner, updateAppearance, uploadBanner } from '@/api/server/appearance';
import resizeBanner from '@/lib/resizeBanner';
import { HEX_COLOR } from '@/lib/accent';
import ServerHeader from '@/components/server/appearance/ServerHeader';

const ICONS = [
    '⛏️',
    '🎮',
    '🏰',
    '⚔️',
    '🛡️',
    '🌲',
    '🌍',
    '🔥',
    '❄️',
    '⚡',
    '🚀',
    '🎨',
    '🛏️',
    '🧱',
    '🏆',
    '👑',
    '💎',
    '🐉',
    '🧟',
    '🪓',
    '🧪',
    '🎯',
    '🏝️',
    '🌙',
];
const COLORS = [
    '#3b82f6',
    '#6366f1',
    '#a855f7',
    '#ec4899',
    '#ef4444',
    '#f97316',
    '#f59e0b',
    '#84cc16',
    '#14b8a6',
    '#06b6d4',
    '#64748b',
];

export default () => {
    const server = ServerContext.useStoreState((state) => state.server.data!);
    const setServerFromState = ServerContext.useStoreActions((actions) => actions.server.setServerFromState);
    const { addError, addFlash, clearFlashes } = useStoreActions(
        (actions: Actions<ApplicationStore>) => actions.flashes
    );

    const [icon, setIcon] = useState(server.appearance.icon ?? '');
    const [accent, setAccent] = useState<string | null>(server.appearance.accent);
    const [saving, setSaving] = useState(false);
    const [busyBanner, setBusyBanner] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);

    const changed = icon !== (server.appearance.icon ?? '') || accent !== server.appearance.accent;

    const store = (next: Partial<typeof server.appearance>) =>
        setServerFromState((s) => ({ ...s, appearance: { ...s.appearance, ...next } }));

    const save = () => {
        clearFlashes('settings');
        setSaving(true);
        updateAppearance(server.uuid, { icon: icon.trim() || null, accent })
            .then((appearance) => {
                store({ icon: appearance.icon, accent: appearance.accent });
                addFlash({ key: 'settings', type: 'success', message: 'Appearance saved.' });
            })
            .catch((error) => addError({ key: 'settings', message: httpErrorToHuman(error) }))
            .then(() => setSaving(false));
    };

    const onFile = (file?: File) => {
        if (!file) return;
        clearFlashes('settings');
        setBusyBanner(true);
        resizeBanner(file)
            .then((blob) => uploadBanner(server.uuid, blob))
            .then((appearance) => store({ banner: appearance.banner }))
            .catch((error) => addError({ key: 'settings', message: httpErrorToHuman(error) }))
            .then(() => {
                setBusyBanner(false);
                if (fileInput.current) fileInput.current.value = '';
            });
    };

    const removeBanner = () => {
        clearFlashes('settings');
        setBusyBanner(true);
        deleteBanner(server.uuid)
            .then(() => store({ banner: null }))
            .catch((error) => addError({ key: 'settings', message: httpErrorToHuman(error) }))
            .then(() => setBusyBanner(false));
    };

    const chip = 'flex h-9 w-9 items-center justify-center rounded-lg border text-lg transition-colors cursor-pointer';

    return (
        <TitledGreyBox title={'Appearance'} css={tw`relative`}>
            <SpinnerOverlay visible={saving || busyBanner} />
            <ServerHeader
                name={server.name}
                description={server.description}
                icon={icon.trim() || null}
                accent={accent}
                banner={server.appearance.banner}
                className={'mb-6'}
            />

            <Label>Banner</Label>
            <div css={tw`flex items-center mb-6`}>
                <input
                    ref={fileInput}
                    type={'file'}
                    accept={'image/png,image/jpeg,image/webp'}
                    css={tw`hidden`}
                    onChange={(e) => onFile(e.target.files?.[0])}
                />
                <Button.Text type={'button'} onClick={() => fileInput.current?.click()}>
                    {server.appearance.banner ? 'Replace image' : 'Upload image'}
                </Button.Text>
                {server.appearance.banner && (
                    <Button.Danger
                        type={'button'}
                        variant={Button.Variants.Secondary}
                        css={tw`ml-2`}
                        onClick={removeBanner}
                    >
                        Remove
                    </Button.Danger>
                )}
                <p css={tw`ml-4 text-xs text-neutral-300`}>PNG, JPEG or WebP. It is cropped to fit.</p>
            </div>

            <Label>Icon</Label>
            <div css={tw`flex flex-wrap gap-2 mb-3`}>
                {ICONS.map((value) => (
                    <button
                        key={value}
                        type={'button'}
                        aria-label={`Use ${value}`}
                        className={chip}
                        style={{
                            background: icon === value ? 'rgb(var(--jt-gray-600))' : 'transparent',
                            borderColor: icon === value ? 'rgb(var(--jt-accent-500))' : 'rgb(var(--jt-gray-500))',
                        }}
                        onClick={() => setIcon(icon === value ? '' : value)}
                    >
                        {value}
                    </button>
                ))}
            </div>
            <input
                type={'text'}
                value={icon}
                maxLength={8}
                placeholder={'…or type your own emoji or letters'}
                onChange={(e) => setIcon(e.target.value)}
                css={tw`w-full max-w-xs mb-6 px-3 py-2 text-sm rounded border border-neutral-500 bg-neutral-800 text-neutral-100`}
            />

            <Label>Accent colour</Label>
            <div css={tw`flex flex-wrap items-center gap-2 mb-2`}>
                <button
                    type={'button'}
                    aria-label={'Default colour'}
                    title={'Default'}
                    className={chip}
                    style={{
                        background: 'transparent',
                        borderColor: accent === null ? 'rgb(var(--jt-accent-500))' : 'rgb(var(--jt-gray-500))',
                        fontSize: 11,
                    }}
                    onClick={() => setAccent(null)}
                >
                    Auto
                </button>
                {COLORS.map((value) => (
                    <button
                        key={value}
                        type={'button'}
                        aria-label={`Use ${value}`}
                        className={chip}
                        style={{
                            background: value,
                            borderColor: accent === value ? 'rgb(var(--jt-gray-50))' : 'transparent',
                            boxShadow: accent === value ? '0 0 0 2px rgb(var(--jt-gray-700)) inset' : 'none',
                        }}
                        onClick={() => setAccent(value)}
                    />
                ))}
                <label css={tw`flex items-center ml-2 text-xs text-neutral-300 cursor-pointer`}>
                    <input
                        type={'color'}
                        value={accent && HEX_COLOR.test(accent) ? accent : '#10b981'}
                        onChange={(e) => setAccent(e.target.value.toLowerCase())}
                        css={tw`w-9 h-9 mr-2 p-0 bg-transparent border-0 cursor-pointer`}
                    />
                    Custom
                </label>
            </div>
            <p css={tw`text-xs text-neutral-300`}>
                Buttons, links and highlights on this server&apos;s pages use this colour for everyone who opens it.
            </p>

            <div css={tw`mt-6 text-right`}>
                <Button type={'button'} disabled={!changed || saving} onClick={save}>
                    Save
                </Button>
            </div>
        </TitledGreyBox>
    );
};
