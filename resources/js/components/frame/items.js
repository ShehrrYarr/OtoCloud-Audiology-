import { escapeHtml, plain, toHtml } from './rich-text';

/** An item's contents on the canvas: the same HTML as app/Reports/Frame/Renderer.php prints. */
export function itemHtml(i, env) {
    switch (i.type) {
        case 'text':
            return `<div class="fr-words" style="${wordsStyle(i, env)}">${toHtml(i.paras, env.fonts, env.values, env.tokens)}</div>`;
        case 'image': {
            const src = env.pictures[i.src];
            if (!src) return `<div class="fr-missing"><span>${escapeHtml(env.missing[i.src] ?? 'Choose a picture')}</span></div>`;
            const flip = i.flip ? 'transform:scaleX(-1);' : '';
            const [l, t, r, b] = i.crop;
            const style = env.missing[i.src]
                ? `inset:0;width:100%;height:100%;object-fit:contain;${flip}`
                : `width:${100 / (1 - l - r)}%;height:${100 / (1 - t - b)}%;left:${(-100 * l) / (1 - l - r)}%;top:${(-100 * t) / (1 - t - b)}%;${flip}`;
            return `<div class="fr-picture" style="border-radius:${i.radius}mm"><img src="${escapeHtml(src)}" alt="" draggable="false" style="${style}"></div>`;
        }
        case 'rect':
        case 'ellipse':
            return `<div class="fr-shape" style="background:${i.fill ?? 'transparent'};${i.stroke ? `border:${i.sw}mm ${i.dash} ${i.stroke};` : ''}border-radius:${i.type === 'ellipse' ? '50%' : `${i.radius}mm`}"></div>`;
        case 'line':
            return `<div class="fr-line" style="border-top:${i.sw}mm ${i.dash} ${i.color}"></div>`;
        case 'icon':
            return `<svg viewBox="0 0 24 24" fill="${i.color}" aria-hidden="true"><path d="${env.icons[i.icon]?.[1] ?? ''}"/></svg>`;
        case 'qr': {
            const qr = env.qr[i.value];
            if (!qr) return `<div class="fr-missing"><span>${i.value ? 'QR code' : 'Type an address for the QR code'}</span></div>`;
            return `<svg viewBox="-2 -2 ${qr.size + 4} ${qr.size + 4}" fill="${i.color}" shape-rendering="crispEdges"><path fill="#fff" d="M-9-9h999v999h-999z"/><path d="${qr.path}"/></svg>`;
        }
    }
    return '';
}

export const wordsStyle = (i, env) => `font-family:${env.fonts[i.font]};font-size:${i.size * 4}pt;line-height:${i.line};color:${i.color}`;

/** What an item is called in the list of layers. */
export function itemName(i, env) {
    if (i.name) return i.name;
    switch (i.type) {
        case 'text': return plain(i.paras).replace(/\{([a-z_]+)\}/g, (all, key) => env.values[key] || env.tokens[key] || all).replace(/\s+/g, ' ').trim().slice(0, 40) || 'Empty text';
        case 'image': return { logo: 'Logo', signature: 'Signature', stamp: 'Stamp' }[i.src] ?? 'Picture';
        case 'rect': return 'Box';
        case 'ellipse': return 'Circle';
        case 'line': return 'Line';
        case 'icon': return env.icons[i.icon]?.[0] ?? 'Icon';
        default: return 'QR code';
    }
}

export const ICON_OF = { text: 'ri-text', image: 'ri-image-line', rect: 'ri-checkbox-blank-line', ellipse: 'ri-checkbox-blank-circle-line', line: 'ri-subtract-line', icon: 'ri-shapes-line', qr: 'ri-qr-code-line' };
