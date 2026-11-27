import React, { useEffect, useState } from 'react';
import { Actions, useStoreActions } from 'easy-peasy';
import tw from 'twin.macro';
import { ApplicationStore } from '@/state';
import { ServerContext } from '@/state/server';
import TitledGreyBox from '@/components/elements/TitledGreyBox';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import Label from '@/components/elements/Label';
import Input from '@/components/elements/Input';
import Switch from '@/components/elements/Switch';
import { Button } from '@/components/elements/button/index';
import { httpErrorToHuman } from '@/api/http';
import {
    DiscordSettings,
    getDiscordSettings,
    removeDiscord,
    sendDiscordTest,
    updateDiscordSettings,
} from '@/api/server/discord';
import { isSnowflake, isWebhookUrl, stateLabel } from '@/lib/discordFormat';

const KEY = 'settings';

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { addError, addFlash, clearFlashes } = useStoreActions(
        (actions: Actions<ApplicationStore>) => actions.flashes
    );

    const [settings, setSettings] = useState<DiscordSettings | null>(null);
    const [busy, setBusy] = useState(false);
    // what the person is editing
    const [webhook, setWebhook] = useState('');
    const [status, setStatus] = useState(false);
    const [alerts, setAlerts] = useState(false);
    const [address, setAddress] = useState(false);
    const [mentionOwner, setMentionOwner] = useState(false);
    const [role, setRole] = useState('');
    // switches are uncontrolled, so they are re-created whenever fresh settings arrive
    const [version, setVersion] = useState(0);

    const apply = (data: DiscordSettings) => {
        setSettings(data);
        setWebhook('');
        setStatus(data.status_enabled);
        setAlerts(data.alerts_enabled);
        setAddress(data.show_address);
        setMentionOwner(data.mention_owner);
        setRole(data.mention_role_id ?? '');
        setVersion((v) => v + 1);
    };

    useEffect(() => {
        getDiscordSettings(uuid)
            .then(apply)
            .catch((error) => addError({ key: KEY, message: httpErrorToHuman(error) }));
    }, [uuid]);

    const hasWebhook = !!settings?.webhook || webhook.trim() !== '';
    const webhookInvalid = webhook.trim() !== '' && !isWebhookUrl(webhook);
    const roleInvalid = role.trim() !== '' && !isSnowflake(role);
    const needsWebhook = (status || alerts) && !hasWebhook;
    const canSave = !busy && !webhookInvalid && !roleInvalid && !needsWebhook;

    const run = (work: () => Promise<void>, done?: string) => {
        clearFlashes(KEY);
        setBusy(true);
        work()
            .then(() => done && addFlash({ key: KEY, type: 'success', message: done }))
            .catch((error) => addError({ key: KEY, message: httpErrorToHuman(error) }))
            .then(() => setBusy(false));
    };

    const save = () =>
        run(async () => {
            apply(
                await updateDiscordSettings(uuid, {
                    ...(webhook.trim() ? { webhook_url: webhook.trim() } : {}),
                    status_enabled: status,
                    alerts_enabled: alerts,
                    show_address: address,
                    mention_owner: mentionOwner,
                    mention_role_id: role.trim() || null,
                })
            );
        }, 'Discord settings saved.');

    const test = () => run(() => sendDiscordTest(uuid), 'Test message sent. Check your Discord channel.');

    const remove = () =>
        run(async () => {
            await removeDiscord(uuid);
            apply(await getDiscordSettings(uuid));
        }, 'Discord integration removed.');

    return (
        <TitledGreyBox title={'Discord'} css={tw`relative`}>
            <SpinnerOverlay visible={busy || !settings} />
            <p css={tw`text-sm text-neutral-300 mb-4`}>
                Show a live status message in a Discord channel and get an alert when the server stops unexpectedly. In
                Discord open <strong>Channel settings → Integrations → Webhooks</strong>, create a webhook and paste its
                URL here.
            </p>

            <Label>Webhook URL</Label>
            <Input
                type={'password'}
                autoComplete={'off'}
                value={webhook}
                placeholder={settings?.webhook ?? 'https://discord.com/api/webhooks/…'}
                onChange={(e) => setWebhook(e.currentTarget.value)}
            />
            {webhookInvalid ? (
                <p css={tw`text-xs text-red-400 mt-1`}>That is not a Discord webhook URL.</p>
            ) : (
                settings?.webhook && (
                    <p css={tw`text-xs text-neutral-400 mt-1`}>
                        A webhook is saved. Paste a new URL only if you want to replace it.
                    </p>
                )
            )}

            {settings && (
                <div key={version} css={tw`mt-6 space-y-4`}>
                    <Switch
                        name={'discord_status'}
                        label={'Live status message'}
                        description={'One message that updates every minute with state, uptime and usage.'}
                        defaultChecked={settings.status_enabled}
                        onChange={(e) => setStatus(e.currentTarget.checked)}
                    />
                    <Switch
                        name={'discord_alerts'}
                        label={'Crash alerts'}
                        description={
                            'A message when the server stops or restarts by itself, and when it is back. Stops you start yourself are not reported.'
                        }
                        defaultChecked={settings.alerts_enabled}
                        onChange={(e) => setAlerts(e.currentTarget.checked)}
                    />
                    <Switch
                        name={'discord_address'}
                        label={'Show the server address'}
                        description={
                            'Adds IP and port to the status message. Anyone who can see the channel will see it.'
                        }
                        defaultChecked={settings.show_address}
                        onChange={(e) => setAddress(e.currentTarget.checked)}
                    />
                    <Switch
                        name={'discord_mention_owner'}
                        label={'Mention the server owner in alerts'}
                        description={
                            settings.owner_linked
                                ? 'Pings the owner’s linked Discord account.'
                                : 'The owner has not linked a Discord account yet (Account → Discord), so nobody would be pinged.'
                        }
                        defaultChecked={settings.mention_owner}
                        onChange={(e) => setMentionOwner(e.currentTarget.checked)}
                    />
                </div>
            )}

            <div css={tw`mt-6`}>
                <Label>Role to mention in alerts (optional)</Label>
                <Input
                    type={'text'}
                    inputMode={'numeric'}
                    value={role}
                    placeholder={'Role ID, for example 123456789012345678'}
                    onChange={(e) => setRole(e.currentTarget.value)}
                />
                {roleInvalid && <p css={tw`text-xs text-red-400 mt-1`}>A role ID is 15 to 25 digits.</p>}
            </div>

            {settings && (settings.last_state || settings.last_error) && (
                <div css={tw`mt-6 text-xs text-neutral-300`}>
                    {settings.last_state && (
                        <p>
                            Last seen: <strong>{stateLabel(settings.last_state)}</strong>
                            {settings.synced_at && <> · {new Date(settings.synced_at).toLocaleString()}</>}
                        </p>
                    )}
                    {settings.last_error && <p css={tw`text-red-400 mt-1`}>{settings.last_error}</p>}
                </div>
            )}
            {needsWebhook && <p css={tw`text-xs text-red-400 mt-4`}>Add a webhook URL to turn these on.</p>}

            <div css={tw`mt-6 flex flex-wrap items-center gap-2`}>
                <Button type={'button'} disabled={!canSave} onClick={save}>
                    Save
                </Button>
                <Button.Text
                    type={'button'}
                    disabled={busy || !settings?.webhook || webhook.trim() !== ''}
                    onClick={test}
                >
                    Send test message
                </Button.Text>
                {settings?.webhook && (
                    <Button.Danger type={'button'} variant={Button.Variants.Secondary} disabled={busy} onClick={remove}>
                        Remove
                    </Button.Danger>
                )}
            </div>
        </TitledGreyBox>
    );
};
