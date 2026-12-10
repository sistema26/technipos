import { useEffect, useRef } from 'react';

export interface KeyboardShortcut {
    /**
     * Key combination string, e.g. "F2", "F8", "Escape", "/", "ctrl+k", "mod+k", "ctrl+p".
     * "mod" matches Meta on macOS and Ctrl on Windows/Linux.
     */
    combo: string;
    handler: (event: KeyboardEvent) => void;
    /** Whether the shortcut triggers when focus is inside an input, textarea, or select. Default: false. */
    allowInInputs?: boolean;
    /** Prevent browser default action when matched. Default: true. */
    preventDefault?: boolean;
    /** Toggle individual shortcut on/off. Default: true. */
    enabled?: boolean;
}

function isEditableElement(target: EventTarget | null): boolean {
    if (!(target instanceof HTMLElement)) {
        return false;
    }
    const tag = target.tagName;
    return (
        tag === 'INPUT' ||
        tag === 'TEXTAREA' ||
        tag === 'SELECT' ||
        target.isContentEditable
    );
}

function matchesCombo(event: KeyboardEvent, combo: string): boolean {
    const parts = combo
        .toLowerCase()
        .split('+')
        .map((part) => part.trim())
        .filter(Boolean);

    if (parts.length === 0) {
        return false;
    }

    const key = parts[parts.length - 1] ?? '';
    const modifiers = new Set(parts.slice(0, -1));

    const wantsMod = modifiers.has('mod');
    const wantsCtrl = modifiers.has('ctrl') || modifiers.has('control');
    const wantsMeta = modifiers.has('meta') || modifiers.has('cmd');
    const wantsAlt = modifiers.has('alt');
    const wantsShift = modifiers.has('shift');

    if (wantsMod) {
        if (!event.ctrlKey && !event.metaKey) {
            return false;
        }
    } else {
        if (wantsCtrl !== event.ctrlKey) {
            return false;
        }
        if (wantsMeta !== event.metaKey) {
            return false;
        }
    }

    if (wantsAlt !== event.altKey) {
        return false;
    }

    // Only enforce shift mismatch if shift wasn't implicitly required to type punctuation like '?'
    if (wantsShift && !event.shiftKey) {
        return false;
    }
    if (!wantsShift && event.shiftKey && /^[a-z0-9]$/.test(key)) {
        return false;
    }

    const pressed = event.key.toLowerCase();
    if (key === 'esc' || key === 'escape') {
        return pressed === 'escape';
    }
    if (key === 'space') {
        return pressed === ' ';
    }
    return pressed === key;
}

/**
 * Register keyboard shortcuts (POS hotkeys F2/F4/F8/F9, Ctrl+K command palette, Escape).
 */
export function useKeyboardShortcuts(
    shortcuts: KeyboardShortcut[],
    enabled = true,
): void {
    const shortcutsRef = useRef(shortcuts);

    useEffect(() => {
        shortcutsRef.current = shortcuts;
    }, [shortcuts]);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        const handleKeyDown = (event: KeyboardEvent) => {
            const inInput = isEditableElement(event.target);

            for (const shortcut of shortcutsRef.current) {
                if (shortcut.enabled === false) {
                    continue;
                }
                if (inInput && !shortcut.allowInInputs) {
                    continue;
                }
                if (matchesCombo(event, shortcut.combo)) {
                    if (shortcut.preventDefault !== false) {
                        event.preventDefault();
                    }
                    shortcut.handler(event);
                    return;
                }
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [enabled]);
}
