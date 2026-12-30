import { day, money } from './format';
import { locale, t } from './i18n';
import { lineDetail, lineName, rateNote, statusName, toPay } from './invoice';
import { pdfPage } from './pdf';

/**
 * Draws the invoice as a picture, for the image and the PDF.
 * The browser draws it, because it joins Khmer letters correctly. PDF tools on the server often do not.
 */
const WIDTH = 800;
const PAD = 40;
const INNER = WIDTH - 2 * PAD;
const SCALE = 2; // Sharp enough to scan the KHQR from a phone.
const QR_HEIGHT = 520;

const TITLE = '"Kantumruy Pro", sans-serif';
const BODY = '"Noto Sans Khmer", sans-serif';
const font = (weight, size, family = BODY) => `${weight} ${size}px ${family}`;
const normal = font(400, 20);
const strong = font(600, 20);
const small = font(400, 17);

const color = (name) => getComputedStyle(document.documentElement).getPropertyValue(`--color-${name}`).trim();

function loadPicture(url) {
    return new Promise((resolve, reject) => {
        const picture = new Image();
        picture.onload = () => resolve(picture);
        picture.onerror = () => reject(new Error(`Could not load ${url}`));
        picture.src = url;
    });
}

/** Khmer has no spaces between words, so the browser finds where a line may break. */
function segments(text, granularity) {
    if (!window.Intl?.Segmenter) return granularity === 'word' ? text.split(/(?<=\s)/) : Array.from(text);

    return [...new Intl.Segmenter(locale(), { granularity }).segment(text)].map((part) => part.segment);
}

function wrap(pen, text, width) {
    const lines = [''];
    const add = (part) => {
        if (lines.at(-1) && pen.measureText((lines.at(-1) + part).trimEnd()).width > width) lines.push('');
        lines[lines.length - 1] += lines.at(-1) ? part : part.trimStart();
    };
    for (const word of segments(text, 'word')) {
        if (pen.measureText(word).width > width) segments(word, 'grapheme').forEach(add);
        else add(word);
    }

    return lines.map((line) => line.trimEnd());
}

async function draw({ business, invoice, lines, khqr }) {
    const pay = toPay(invoice);
    const pictures = pay.paid ? [] : await Promise.all(khqr.map(async (currency) => ({ currency, picture: await loadPicture(`/khqr/${currency}`) })));
    const words = JSON.stringify([business, invoice, lines]) + document.body.textContent;
    await Promise.all([normal, strong, small, font(700, 28, TITLE)].map((face) => document.fonts.load(face, words)));

    const [ink, soft, line, danger] = ['ink', 'soft', 'line', 'danger'].map(color);
    const steps = []; // Measure first, because the height is only known at the end.
    const ruler = document.createElement('canvas').getContext('2d');
    let y = PAD;

    /** Write text and return its height. It does not move down by itself. */
    function write(text, { x = PAD, top = y, width = INNER, face = normal, fill = ink, align = 'left', height } = {}) {
        ruler.font = face;
        const size = Number(face.match(/(\d+)px/)[1]);
        const step = height ?? size * 1.6;
        const rows = wrap(ruler, String(text), width);
        rows.forEach((row, i) => steps.push((pen) => {
            Object.assign(pen, { font: face, fillStyle: fill, textAlign: align, textBaseline: 'alphabetic' });
            pen.fillText(row, x, top + i * step + step / 2 + size * 0.35);
        }));

        return rows.length * step;
    }
    const rule = () => {
        const at = y;
        steps.push((pen) => { pen.fillStyle = line; pen.fillRect(PAD, at, INNER, 1); });
    };
    const box = (x, top, width, height, radius, fill, stroke) => steps.push((pen) => {
        pen.beginPath();
        pen.roundRect(x, top, width, height, radius);
        if (fill) { pen.fillStyle = fill; pen.fill(); }
        if (stroke) { pen.strokeStyle = stroke; pen.lineWidth = 1.5; pen.stroke(); }
    });

    // Business name, with the status on the right.
    const badge = statusName(invoice.status);
    const [badgeFill, badgeInk] = { part: [color('repair-wash'), color('repair')], overdue: ['white', danger] }[invoice.status] ?? [color('wash'), ink];
    ruler.font = strong;
    const badgeWidth = ruler.measureText(badge).width + 28;
    box(WIDTH - PAD - badgeWidth, y + 2, badgeWidth, 40, 8, badgeFill, invoice.status === 'overdue' ? danger : null);
    write(badge, { x: WIDTH - PAD - badgeWidth / 2, top: y + 2, width: badgeWidth, face: strong, fill: badgeInk, align: 'center', height: 40 });
    y += write(business.name, { width: INNER - badgeWidth - 20, face: font(700, 28, TITLE) });
    if (business.phone) y += write(business.phone);
    y += write(invoice.code, { fill: soft }) + 16;
    rule();
    y += 16;

    const column = (INNER - 24) / 2;
    const fact = (label, value, x = PAD, width = column) => {
        const height = write(label, { x, width, face: small, fill: soft });

        return height + write(value, { x, top: y + height, width, face: strong });
    };
    const right = PAD + column + 24;
    y += Math.max(fact(t('renter'), invoice.renter), fact(t('room_label'), invoice.room, right)) + 12;
    y += fact(t('period'), `${day(invoice.period_from, locale())} – ${day(invoice.period_to, locale())}`, PAD, INNER) + 12;
    y += Math.max(fact(t('issued_on'), day(invoice.issued_on, locale())), fact(t('due_on'), day(invoice.due_on, locale()), right)) + 16;

    for (const row of lines) {
        rule();
        y += 12;
        const amount = money(row.amount, row.currency);
        ruler.font = strong;
        const width = INNER - ruler.measureText(amount).width - 24;
        write(amount, { x: WIDTH - PAD, face: strong, align: 'right' });
        y += write(lineName(row), { width, face: strong });
        if (lineDetail(row)) y += write(lineDetail(row), { width, face: small, fill: soft });
        y += 12;
    }
    rule();
    y += 20;

    // The amount to pay, on navy.
    const top = y;
    const place = steps.length;
    const inside = { x: PAD + 24, width: INNER - 48, fill: 'white' };
    y += 18;
    y += write(pay.label, inside);
    y += write(money(pay.usd, 'USD'), { ...inside, face: font(700, 36, TITLE) });
    y += write(`${t('or')} ${money(pay.khr, 'KHR')}`, { ...inside, face: font(700, 26, TITLE) });
    if (pay.partly) y += write(`${t('invoice_total')}: ${money(invoice.total_usd, 'USD')} ${t('or')} ${money(invoice.total_khr, 'KHR')}`, { ...inside, face: small });
    y += 18;
    box(PAD, top, INNER, y - top, 12, ink);
    steps.splice(place, 0, steps.pop()); // Behind the words.
    y += 10;
    y += write(rateNote(invoice), { face: small, fill: soft });

    if (pictures.length) {
        y += 16;
        rule();
        y += 16;
        y += write(t('scan_to_pay'), { face: strong }) + 8;
        const room = pictures.length > 1 ? column : INNER;
        const sizes = pictures.map(({ picture }) => {
            const fit = Math.min(room / picture.naturalWidth, QR_HEIGHT / picture.naturalHeight);

            return [picture.naturalWidth * fit, picture.naturalHeight * fit];
        });
        const tallest = Math.max(...sizes.map(([, height]) => height));
        const from = y;
        pictures.forEach(({ currency, picture }, i) => {
            const [width, height] = sizes[i];
            const middle = PAD + i * (column + 24) + room / 2;
            steps.push((pen) => { pen.imageSmoothingQuality = 'high'; pen.drawImage(picture, middle - width / 2, from, width, height); });
            write(t(currency.toLowerCase()), { x: middle, top: from + tallest + 6, width: room, face: small, align: 'center' });
        });
        y += tallest + 6 + 17 * 1.6;
    }
    y += PAD;

    const canvas = document.createElement('canvas');
    [canvas.width, canvas.height] = [WIDTH * SCALE, Math.ceil(y) * SCALE];
    const pen = canvas.getContext('2d');
    pen.scale(SCALE, SCALE);
    pen.fillStyle = 'white';
    pen.fillRect(0, 0, WIDTH, Math.ceil(y));
    steps.forEach((step) => step(pen));

    return canvas;
}

const toBlob = (canvas, type, quality) => new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('The picture is empty.'))), type, quality));

/** Save the invoice on this phone or computer, as "image" or "pdf". */
export async function saveInvoice(page, kind) {
    const canvas = await draw(page);
    const file = kind === 'pdf'
        ? pdfPage(new Uint8Array(await (await toBlob(canvas, 'image/jpeg', 0.95)).arrayBuffer()), canvas.width, canvas.height)
        : await toBlob(canvas, 'image/png');

    const url = URL.createObjectURL(file);
    const link = document.createElement('a');
    Object.assign(link, { href: url, download: `${page.invoice.code}.${kind === 'pdf' ? 'pdf' : 'png'}` });
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 60000); // Some phones read it a little later.
}
