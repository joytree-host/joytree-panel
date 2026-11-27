const WEBHOOK =
    /^https:\/\/(?:(?:canary|ptb)\.)?discord(?:app)?\.com\/api(?:\/v\d+)?\/webhooks\/\d{15,25}\/[A-Za-z0-9_-]{20,120}$/;
const SNOWFLAKE = /^\d{15,25}$/;

/** Same rule the panel applies on the server: only real Discord webhook URLs. */
export const isWebhookUrl = (value: string): boolean => WEBHOOK.test(value.trim());

export const isSnowflake = (value: string): boolean => SNOWFLAKE.test(value.trim());

const STATE_LABELS: Record<string, string> = {
    running: 'Online',
    starting: 'Starting',
    stopping: 'Stopping',
    offline: 'Offline',
    unreachable: 'Node unreachable',
    suspended: 'Suspended',
    installing: 'Installing',
};

export const stateLabel = (state: string | null): string => (state ? STATE_LABELS[state] ?? state : 'Not checked yet');

/** Maps the account page's ?result= code to a message. Only known codes produce text, anything else is ignored. */
export const linkResultMessage = (result: string | null): { type: 'success' | 'error'; message: string } | null => {
    switch (result) {
        case 'linked':
            return { type: 'success', message: 'Your Discord account is linked.' };
        case 'taken':
            return { type: 'error', message: 'That Discord account is already linked to another panel account.' };
        case 'denied':
            return { type: 'error', message: 'Linking was cancelled on Discord.' };
        case 'failed':
            return { type: 'error', message: 'Linking did not work. Please try again.' };
        default:
            return null;
    }
};
