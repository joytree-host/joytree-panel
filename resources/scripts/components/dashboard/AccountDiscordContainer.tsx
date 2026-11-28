import React, { useEffect, useState } from 'react';
import tw from 'twin.macro';
import ContentBox from '@/components/elements/ContentBox';
import SpinnerOverlay from '@/components/elements/SpinnerOverlay';
import FlashMessageRender from '@/components/FlashMessageRender';
import PageContentBlock from '@/components/elements/PageContentBlock';
import { Button } from '@/components/elements/button/index';
import useFlash, { useFlashKey } from '@/plugins/useFlash';
import { DiscordAccountState, getDiscordAccount, startDiscordLink, unlinkDiscord } from '@/api/account/discord';
import { linkResultMessage } from '@/lib/discordFormat';

export default () => {
    const { clearFlashes, clearAndAddHttpError } = useFlashKey('account');
    const { addFlash } = useFlash();
    const [state, setState] = useState<DiscordAccountState | null>(null);
    const [busy, setBusy] = useState(false);

    const load = () =>
        getDiscordAccount()
            .then(setState)
            .catch((error) => clearAndAddHttpError(error));

    useEffect(() => {
        const result = linkResultMessage(new URLSearchParams(window.location.search).get('result'));
        if (result) {
            addFlash({ key: 'account', type: result.type, message: result.message });
            // drop the code from the address bar so a refresh does not show the message again
            window.history.replaceState(null, '', window.location.pathname);
        }
        load();
    }, []);

    const link = () => {
        clearFlashes();
        setBusy(true);
        startDiscordLink()
            .then((url) => window.location.assign(url))
            .catch((error) => {
                clearAndAddHttpError(error);
                setBusy(false);
            });
    };

    const unlink = () => {
        clearFlashes();
        setBusy(true);
        unlinkDiscord()
            .then(load)
            .catch((error) => clearAndAddHttpError(error))
            .then(() => setBusy(false));
    };

    const account = state?.account;

    return (
        <PageContentBlock title={'Discord'}>
            <FlashMessageRender byKey={'account'} />
            <div css={tw`my-10 md:w-1/2`}>
                <ContentBox title={'Linked Discord account'} css={tw`relative`}>
                    <SpinnerOverlay visible={busy || !state} />
                    {account ? (
                        <div css={tw`flex items-center`}>
                            {account.avatar && (
                                <img
                                    src={account.avatar}
                                    alt={''}
                                    css={tw`h-12 w-12 rounded-full mr-4 flex-none`}
                                    referrerPolicy={'no-referrer'}
                                />
                            )}
                            <div css={tw`flex-1 min-w-0`}>
                                <p css={tw`font-medium truncate`}>{account.username}</p>
                                <p css={tw`text-xs text-neutral-300 mt-1`}>
                                    Server alerts can mention you when you own the server.
                                </p>
                            </div>
                            <Button.Danger
                                type={'button'}
                                variant={Button.Variants.Secondary}
                                disabled={busy}
                                onClick={unlink}
                            >
                                Unlink
                            </Button.Danger>
                        </div>
                    ) : state && !state.configured ? (
                        <p css={tw`text-sm text-neutral-300`}>
                            Linking is not set up on this panel yet. An administrator needs to add the Discord
                            application keys (see the README).
                        </p>
                    ) : (
                        <div>
                            <p css={tw`text-sm text-neutral-300 mb-4`}>
                                Link your Discord account so server crash alerts can mention you. This panel only reads
                                your public Discord name and avatar, and never gets access to your messages or servers.
                            </p>
                            <Button type={'button'} disabled={busy} onClick={link}>
                                Link Discord
                            </Button>
                        </div>
                    )}
                </ContentBox>
            </div>
        </PageContentBlock>
    );
};
