export {};

declare global {
    interface Window {
        bootTerminal?: () => void;
        __INITIAL_SYMBOL__?: string | null;
        __TERMINAL_BOOTED__?: boolean;
        EMLIST?: any[];
        __TERMINAL_DB?: any;
        jQuery?: any;
    }
}
