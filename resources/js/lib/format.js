/** Money arrives as a whole number: riel, or US cents. */
export function money(amount, currency) {
    if (currency === 'USD') {
        const cents = amount % 100;
        const dollars = Math.trunc(amount / 100).toLocaleString('en-US');

        return `$${dollars}${cents ? `.${String(cents).padStart(2, '0')}` : ''}`;
    }

    return `${amount.toLocaleString('en-US')} ៛`;
}

/** "$120 + 40,000 ៛": the two currencies are never mixed. */
export function both({ usd, khr }) {
    return [(usd || !khr) && money(usd, 'USD'), khr && money(khr, 'KHR')].filter(Boolean).join(' + ');
}

export function dateTime(iso, locale) {
    if (locale === 'km') {
        // Swedish writes "2026-12-31 14:05", which is easy to split.
        const [date, time] = new Intl.DateTimeFormat('sv-SE', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Phnom_Penh' }).format(new Date(iso)).split(' ');

        return `${day(date, locale)} ម៉ោង ${time}`;
    }

    return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Phnom_Penh' }).format(new Date(iso));
}

// Many browsers do not know the Khmer month names.
const khmerMonths = ['មករា', 'កុម្ភៈ', 'មីនា', 'មេសា', 'ឧសភា', 'មិថុនា', 'កក្កដា', 'សីហា', 'កញ្ញា', 'តុលា', 'វិច្ឆិកា', 'ធ្នូ'];

/** A plain calendar date such as "2026-12-31". It has no time, so it never shifts by a day. */
export function day(value, locale) {
    if (!value) return '';
    if (locale === 'km') {
        const [year, month, date] = value.split('-').map(Number);

        return `${date} ${khmerMonths[month - 1]} ${year}`;
    }

    return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(`${value}T00:00:00Z`));
}

/** "2026-12" becomes "Dec", or the Khmer month name. */
export function monthName(value, locale) {
    const month = Number(value.slice(5, 7));

    return locale === 'km' ? khmerMonths[month - 1] : new Intl.DateTimeFormat('en-GB', { month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 1)));
}

/** "2026-12" becomes "December 2026", or the same in Khmer. */
export function monthYear(value, locale) {
    const [year, month] = value.split('-').map(Number);

    return locale === 'km' ? `${khmerMonths[month - 1]} ${year}` : new Intl.DateTimeFormat('en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, 1)));
}

/** Short dollars for a small space: "$950", "$12.5K". */
export function shortDollars(cents) {
    const dollars = cents / 100;

    return dollars < 10000 ? `$${Math.round(dollars).toLocaleString('en-US')}` : `$${Number((dollars / 1000).toFixed(1)).toLocaleString('en-US')}K`;
}
