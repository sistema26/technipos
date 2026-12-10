import { useEffect, useRef, useState } from 'react';

/**
 * Debounce a reactive value (ideal for POS/catalog search inputs and server filters).
 */
export function useDebounce<T>(value: T, delayMs = 300): T {
    const [debounced, setDebounced] = useState<T>(value);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setDebounced(value);
        }, delayMs);

        return () => window.clearTimeout(timer);
    }, [value, delayMs]);

    return debounced;
}

/**
 * Returns a debounced version of a callback function that automatically cleans up on unmount.
 */
export function useDebouncedCallback<Args extends unknown[]>(
    callback: (...args: Args) => void,
    delayMs = 300,
): (...args: Args) => void {
    const callbackRef = useRef(callback);
    const timerRef = useRef<number | null>(null);

    useEffect(() => {
        callbackRef.current = callback;
    }, [callback]);

    useEffect(() => {
        return () => {
            if (timerRef.current !== null) {
                window.clearTimeout(timerRef.current);
            }
        };
    }, []);

    return (...args: Args) => {
        if (timerRef.current !== null) {
            window.clearTimeout(timerRef.current);
        }
        timerRef.current = window.setTimeout(() => {
            callbackRef.current(...args);
        }, delayMs);
    };
}
