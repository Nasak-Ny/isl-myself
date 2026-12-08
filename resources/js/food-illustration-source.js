const maxSourceBytes = 10 * 1024 * 1024;
const maxSide = 8192;
const maxPixels = 40_000_000;

function tag(bytes, offset, length = 4) {
    return String.fromCharCode(...bytes.subarray(offset, offset + length));
}

function pngDimensions(bytes, view) {
    if (bytes.length < 33 || view.getUint32(8) !== 13 || tag(bytes, 12) !== 'IHDR') throw new Error('invalid');
    let hasImageData = false;
    for (let offset = 8; offset + 12 <= bytes.length;) {
        const length = view.getUint32(offset);
        const end = offset + 12 + length;
        if (end > bytes.length) throw new Error('invalid');

        const type = tag(bytes, offset + 4);
        if (['acTL', 'fcTL', 'fdAT'].includes(type)) throw new Error('animated');
        if (type === 'IDAT') hasImageData = true;
        if (type === 'IEND') {
            if (hasImageData && length === 0 && end === bytes.length) {
                return [view.getUint32(16), view.getUint32(20)];
            }
            break;
        }
        offset = end;
    }

    throw new Error('invalid');
}

function jpegDimensions(bytes, view) {
    if (view.getUint16(bytes.length - 2) !== 0xffd9) throw new Error('invalid');
    let dimensions;
    for (let offset = 2; offset < bytes.length;) {
        if (bytes[offset++] !== 0xff) throw new Error('invalid');
        while (bytes[offset] === 0xff) offset++;
        const marker = bytes[offset++];

        if (offset + 2 > bytes.length) break;
        const length = view.getUint16(offset);
        if (length < 2 || offset + length > bytes.length) break;
        if (marker === 0xda && dimensions) return dimensions; // Start of the encoded scan.

        if (marker >= 0xc0 && marker <= 0xcf && ![0xc4, 0xc8, 0xcc].includes(marker)) {
            if (length < 8 || dimensions) break;
            dimensions = [view.getUint16(offset + 5), view.getUint16(offset + 3)];
        }
        offset += length;
    }

    throw new Error('invalid');
}

function webpDimensions(bytes, view) {
    if (view.getUint32(4, true) + 8 !== bytes.length) throw new Error('invalid');
    let frame;
    let canvas;
    let offset = 12;
    for (; offset + 8 <= bytes.length;) {
        const type = tag(bytes, offset);
        const length = view.getUint32(offset + 4, true);
        const start = offset + 8;
        const end = start + length + (length % 2);
        if (end > bytes.length) throw new Error('invalid');
        if (type === 'ANIM' || type === 'ANMF') throw new Error('animated');

        if (type === 'VP8X') {
            if (length !== 10 || canvas) throw new Error('invalid');
            if (bytes[start] & 0x02) throw new Error('animated');
            // Canvas width and height are 24-bit values starting at bytes 4 and 7 of VP8X.
            canvas = [
                (view.getUint16(start + 4, true) | (bytes[start + 6] << 16)) + 1,
                (view.getUint16(start + 7, true) | (bytes[start + 9] << 16)) + 1,
            ];
        } else if (type === 'VP8 ' && length >= 10 && bytes[start + 3] === 0x9d && bytes[start + 4] === 0x01 && bytes[start + 5] === 0x2a) {
            if (frame) throw new Error('invalid');
            frame = [view.getUint16(start + 6, true) & 0x3fff, view.getUint16(start + 8, true) & 0x3fff];
        } else if (type === 'VP8L' && length >= 5 && bytes[start] === 0x2f) {
            if (frame) throw new Error('invalid');
            const dimensions = view.getUint32(start + 1, true);
            frame = [(dimensions & 0x3fff) + 1, ((dimensions >>> 14) & 0x3fff) + 1];
        }
        offset = end;
    }

    if (offset !== bytes.length || !frame || (canvas && (canvas[0] !== frame[0] || canvas[1] !== frame[1]))) {
        throw new Error('invalid');
    }

    return frame;
}

export async function inspectIllustrationSource(file) {
    if (file.size > maxSourceBytes) throw new Error('fileSize');
    if (file.size < 12) throw new Error('invalid');

    const bytes = new Uint8Array(await file.arrayBuffer());
    const view = new DataView(bytes.buffer);
    let dimensions;
    if (view.getUint32(0) === 0x89504e47 && view.getUint32(4) === 0x0d0a1a0a) {
        dimensions = pngDimensions(bytes, view);
    } else if (view.getUint16(0) === 0xffd8) {
        dimensions = jpegDimensions(bytes, view);
    } else if (tag(bytes, 0) === 'RIFF' && tag(bytes, 8) === 'WEBP') {
        dimensions = webpDimensions(bytes, view);
    } else {
        throw new Error('invalid');
    }

    const [width, height] = dimensions;
    if (width < 1 || height < 1) throw new Error('invalid');
    if (Math.max(width, height) > maxSide || width * height > maxPixels) throw new Error('dimensions');

    return dimensions;
}
