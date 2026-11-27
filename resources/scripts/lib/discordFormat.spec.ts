import { isSnowflake, isWebhookUrl, linkResultMessage, stateLabel } from '@/lib/discordFormat';

const id = '123456789012345678';
const token = 'abcdefghijklmnopqrstuvwxyz_ABCDEF-0123456789';

describe('discordFormat', () => {
    it('accepts real Discord webhook URLs', () => {
        expect(isWebhookUrl(`https://discord.com/api/webhooks/${id}/${token}`)).toBe(true);
        expect(isWebhookUrl(`  https://discordapp.com/api/v10/webhooks/${id}/${token} `)).toBe(true);
    });

    it('rejects look-alikes', () => {
        expect(isWebhookUrl(`http://discord.com/api/webhooks/${id}/${token}`)).toBe(false);
        expect(isWebhookUrl(`https://discord.com.evil.example/api/webhooks/${id}/${token}`)).toBe(false);
        expect(isWebhookUrl(`https://discord.com/api/webhooks/${id}/${token}?x=1`)).toBe(false);
        expect(isWebhookUrl('')).toBe(false);
    });

    it('checks role ids', () => {
        expect(isSnowflake(id)).toBe(true);
        expect(isSnowflake('12345')).toBe(false);
        expect(isSnowflake('role-name')).toBe(false);
    });

    it('labels states', () => {
        expect(stateLabel('running')).toBe('Online');
        expect(stateLabel(null)).toBe('Not checked yet');
    });

    it('only turns known result codes into messages', () => {
        expect(linkResultMessage('linked')?.type).toBe('success');
        expect(linkResultMessage('taken')?.type).toBe('error');
        expect(linkResultMessage('<script>')).toBeNull();
        expect(linkResultMessage(null)).toBeNull();
    });
});
