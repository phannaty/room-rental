import { usePage } from '@inertiajs/vue3';
import en from '../lang/en.json';
import km from '../lang/km.json';

const words = { en, km };

export const locale = () => usePage().props?.locale ?? 'km';

/** t('floor_n', { n: 2 }) gives "Floor 2" in the current language. */
export function t(key, values = {}) {
    const text = words[locale()]?.[key] ?? en[key] ?? key;

    return text.replace(/\{(\w+)\}/g, (match, name) => values[name] ?? match);
}
