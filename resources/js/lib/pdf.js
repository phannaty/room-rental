const [A4_WIDTH, A4_HEIGHT, MARGIN] = [595.28, 841.89, 28]; // points

/** A PDF of one A4 page with one JPEG picture, as large as fits, at the top. */
export function pdfPage(jpeg, width, height) {
    const fit = Math.min((A4_WIDTH - 2 * MARGIN) / width, (A4_HEIGHT - 2 * MARGIN) / height);
    const [w, h] = [width * fit, height * fit];
    const place = `q ${w.toFixed(2)} 0 0 ${h.toFixed(2)} ${((A4_WIDTH - w) / 2).toFixed(2)} ${(A4_HEIGHT - MARGIN - h).toFixed(2)} cm /Invoice Do Q`;

    const parts = [];
    const starts = [];
    let size = 0;
    const add = (part) => {
        const bytes = typeof part === 'string' ? new TextEncoder().encode(part) : part;
        parts.push(bytes);
        size += bytes.length;
    };
    const object = (...body) => {
        starts.push(size);
        add(`${starts.length} 0 obj\n`);
        body.forEach(add);
        add('\nendobj\n');
    };

    add('%PDF-1.4\n');
    object('<< /Type /Catalog /Pages 2 0 R >>');
    object('<< /Type /Pages /Kids [3 0 R] /Count 1 >>');
    object(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${A4_WIDTH} ${A4_HEIGHT}] /Resources << /XObject << /Invoice 4 0 R >> >> /Contents 5 0 R >>`);
    object(`<< /Type /XObject /Subtype /Image /Width ${width} /Height ${height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>\nstream\n`, jpeg, '\nendstream');
    object(`<< /Length ${place.length} >>\nstream\n${place}\nendstream`);

    const table = size;
    // Every row of this table must be exactly 20 bytes.
    add(`xref\n0 ${starts.length + 1}\n0000000000 65535 f \n${starts.map((start) => `${String(start).padStart(10, '0')} 00000 n \n`).join('')}`);
    add(`trailer\n<< /Size ${starts.length + 1} /Root 1 0 R >>\nstartxref\n${table}\n%%EOF\n`);

    return new Blob(parts, { type: 'application/pdf' });
}
