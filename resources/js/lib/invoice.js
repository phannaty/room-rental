import { money } from './format';
import { t } from './i18n';

/** Words and amounts of an invoice, the same on screen and in the downloaded file. */
export const lineName = (line) => (line.type === 'charge' ? line.name : t(`line_${line.type}`));

export function lineDetail(line) {
    const price = money(line.unit_price, line.currency);
    if (line.meter_to !== null) return `${line.meter_from.toLocaleString('en-US')} → ${line.meter_to.toLocaleString('en-US')}: ${line.quantity.toLocaleString('en-US')} ${t(`unit_${line.type}`)} × ${price}`;
    const parts = line.quantity > 1 || line.days ? [`${line.quantity > 1 ? `${line.quantity} × ` : ''}${price}`] : [];
    if (line.days) parts.push(t('days_of', { days: line.days, month: line.days_in_month }));

    return parts.join(' · ');
}

export function toPay(invoice) {
    const paid = invoice.status === 'paid';
    const partly = !paid && invoice.left.khr < invoice.total_khr;

    return { paid, partly, label: t(paid ? 'invoice_total' : partly ? 'left_to_pay' : 'total_to_pay'), ...(partly ? invoice.left : { usd: invoice.total_usd, khr: invoice.total_khr }) };
}

export const rateNote = (invoice) => [
    t('rate_used', { rate: money(invoice.exchange_rate, 'KHR') }),
    invoice.subtotal_usd && invoice.subtotal_khr ? t('made_of', { usd: money(invoice.subtotal_usd, 'USD'), khr: money(invoice.subtotal_khr, 'KHR') }) : '',
].filter(Boolean).join(' ');

export const statusName = (status) => `${status === 'paid' ? '✓ ' : ''}${t(`invoice_${status}`)}`;
