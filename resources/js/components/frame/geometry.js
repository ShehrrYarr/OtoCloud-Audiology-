/** Moving, resizing and lining up items on the header and footer canvas. Millimetres, no DOM. */

export const round = (value, step = 0.01) => Number((Math.round(value / step) * step).toFixed(2));

const rad = (deg) => ((deg || 0) * Math.PI) / 180;

/** The upright box around an item, also when it is turned. */
export function bounds(i) {
    const c = Math.abs(Math.cos(rad(i.rot)));
    const s = Math.abs(Math.sin(rad(i.rot)));
    const w = i.w * c + i.h * s;
    const h = i.w * s + i.h * c;
    return { x: i.x + (i.w - w) / 2, y: i.y + (i.h - h) / 2, w, h };
}

/** The box around several boxes. */
export function around(boxes) {
    const x = Math.min(...boxes.map((b) => b.x));
    const y = Math.min(...boxes.map((b) => b.y));
    return { x, y, w: Math.max(...boxes.map((b) => b.x + b.w)) - x, h: Math.max(...boxes.map((b) => b.y + b.h)) - y };
}

/**
 * The item after dragging a handle (n, s, e, w and their corners) by dx, dy on the page.
 * The opposite side or corner stays where it is, also when the item is turned.
 */
export function resize(o, handle, dx, dy, { ratio = false, min = 2, maxW = Infinity, maxH = Infinity } = {}) {
    const c = Math.cos(rad(o.rot));
    const s = Math.sin(rad(o.rot));
    const sx = handle.includes('e') ? 1 : handle.includes('w') ? -1 : 0;
    const sy = handle.includes('s') ? 1 : handle.includes('n') ? -1 : 0;
    let w = sx ? o.w + sx * (dx * c + dy * s) : o.w;
    let h = sy ? o.h + sy * (-dx * s + dy * c) : o.h;

    if (ratio) {
        let factor = sx && sy ? Math.max(w / o.w, h / o.h) : sx ? w / o.w : h / o.h;
        factor = Math.max(factor, min / Math.min(o.w, o.h));
        factor = Math.min(factor, maxW / o.w, maxH / o.h);
        w = o.w * factor;
        h = o.h * factor;
    } else {
        w = Math.max(sx ? min : 0, Math.min(maxW, w));
        h = Math.max(sy ? min : 0, Math.min(maxH, h));
    }

    const ax = (sx * (w - o.w)) / 2;
    const ay = (sy * (h - o.h)) / 2;
    const cx = o.x + o.w / 2 + c * ax - s * ay;
    const cy = o.y + o.h / 2 + s * ax + c * ay;
    return { x: round(cx - w / 2), y: round(cy - h / 2), w: round(w), h: round(h) };
}

/**
 * Cropping by dragging a side of a picture: the picture keeps its size and place, its frame changes.
 * crop = [left, top, right, bottom] as parts of the whole picture.
 */
export function cropSide(o, handle, dx, dy, min = 3) {
    const crop = [...o.crop];
    const wide = handle === 'e' || handle === 'w';
    const [a, b] = wide ? [0, 2] : [1, 3];
    const size = wide ? o.w : o.h;
    const whole = size / (1 - crop[a] - crop[b]);
    const moving = handle === 'e' || handle === 's' ? b : a;
    const most = size + crop[moving] * whole;
    const box = resize(o, handle, dx, dy, { min, maxW: wide ? most : Infinity, maxH: wide ? Infinity : most });
    crop[moving] = Math.max(0, Number((1 - crop[moving === a ? b : a] - (wide ? box.w : box.h) / whole).toFixed(4)));
    return { ...box, crop };
}

/** Lines that items can be level with. */
export function snapLines(boxes, page) {
    const x = [...page.x];
    const y = [...page.y];
    for (const b of boxes) {
        x.push(b.x, b.x + b.w / 2, b.x + b.w);
        y.push(b.y, b.y + b.h / 2, b.y + b.h);
    }
    return { x, y };
}

/** The nearest line for any of the given places: how far to move, and which lines are then met. */
export function nearest(places, lines, reach) {
    let best = null;
    for (const place of places) {
        for (const line of lines) {
            const by = line - place;
            if (Math.abs(by) <= reach && (best === null || Math.abs(by) < Math.abs(best) - 1e-6)) best = by;
        }
    }
    if (best === null) return { by: 0, at: [], hit: false };
    const at = [...new Set(places.flatMap((p) => lines.filter((l) => Math.abs(l - p - best) < 0.02)).map((l) => round(l)))];
    return { by: best, at, hit: true };
}

/** New left or top for each box, lined up within an area. */
export function align(boxes, area, where) {
    return boxes.map((b) => {
        switch (where) {
            case 'left': return { x: area.x };
            case 'center': return { x: area.x + (area.w - b.w) / 2 };
            case 'right': return { x: area.x + area.w - b.w };
            case 'top': return { y: area.y };
            case 'middle': return { y: area.y + (area.h - b.h) / 2 };
            default: return { y: area.y + area.h - b.h };
        }
    });
}

/** New left (or top) for each box so that the spaces between them are equal. The first and last stay. */
export function distribute(boxes, axis = 'x') {
    const size = axis === 'x' ? 'w' : 'h';
    const order = boxes.map((_, i) => i).sort((a, b) => boxes[a][axis] + boxes[a][size] / 2 - boxes[b][axis] - boxes[b][size] / 2);
    const first = boxes[order[0]];
    const last = boxes[order.at(-1)];
    const space = (last[axis] + last[size] - first[axis] - boxes.reduce((sum, b) => sum + b[size], 0)) / (boxes.length - 1);
    const at = [];
    let next = first[axis];
    for (const i of order) {
        at[i] = next;
        next += boxes[i][size] + space;
    }
    return at;
}
