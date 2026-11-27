import { IconDefinition } from '@fortawesome/fontawesome-svg-core';

export interface Command {
    id: string;
    group: string;
    title: string;
    subtitle?: string;
    /** Extra words that should find this command but are not shown. */
    keywords?: string;
    icon: IconDefinition;
    /** File results are matched against the last path segment of what was typed, not the whole query. */
    scope?: 'file';
    /** Called when the command is chosen. The palette closes itself afterwards. */
    run: () => void;
}
