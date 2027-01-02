/**
 * Text in which every word can have its own look, as data (see app/Reports/Frame/RichText.php):
 * [{ align, runs: [{ t, b, i, u, s, c, f }] }]. Places in the text are counted in letters, a new line as one.
 */
const KEYS = ['b', 'i', 'u', 's', 'c', 'f'];

export const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

const look = (run) => JSON.stringify(KEYS.map((k) => run[k] ?? null));

export const textOf = (para) => para.runs.map((r) => r.t).join('');

export const plain = (paras) => paras.map(textOf).join('\n');

/** Neighbours that look the same become one run. */
export function tidy(paras) {
    return paras.map((para) => {
        const runs = [];
        for (const run of para.runs) {
            if (!run.t) continue;
            const last = runs.at(-1);
            if (last && look(last) === look(run)) last.t += run.t;
            else runs.push({ ...run });
        }
        return { align: para.align ?? 'left', runs };
    });
}

/** Calls back with [run, from, to] for the part of each run between two places. */
function cut(paras, from, to, change) {
    let at = 0;
    return tidy(paras.map((para) => {
        const runs = [];
        for (const run of para.runs) {
            const a = Math.max(0, Math.min(run.t.length, from - at));
            const b = Math.max(0, Math.min(run.t.length, to - at));
            if (a < b) runs.push({ ...run, t: run.t.slice(0, a) }, change({ ...run, t: run.t.slice(a, b) }), { ...run, t: run.t.slice(b) });
            else runs.push(run);
            at += run.t.length;
        }
        at += 1;
        return { ...para, runs };
    }));
}

/** The look of everything between two places changed; a value of null takes it back to the text box's own. */
export function style(paras, from, to, patch) {
    return cut(paras, from, to, (run) => {
        for (const [key, value] of Object.entries(patch)) {
            if (value === null || value === false) delete run[key];
            else run[key] = value;
        }
        return run;
    });
}

/** The look between two places; null for what differs from word to word. */
export function styleOf(paras, from, to, base) {
    const seen = [];
    cut(paras, from, to, (run) => {
        seen.push({ b: !!run.b, i: !!run.i, u: !!run.u, s: run.s ?? base.size, c: run.c ?? base.color, f: run.f ?? base.font });
        return run;
    });
    if (!seen.length) return { b: false, i: false, u: false, s: base.size, c: base.color, f: base.font };
    return Object.fromEntries(KEYS.map((k) => [k, seen.every((s) => s[k] === seen[0][k]) ? seen[0][k] : null]));
}

export const length = (paras) => plain(paras).length;

/** Numbers of the paragraphs between two places. */
export function parasBetween(paras, from, to) {
    let at = 0;
    return paras.flatMap((para, i) => {
        const end = at + textOf(para).length;
        const inside = from <= end && to >= at;
        at = end + 1;
        return inside ? [i] : [];
    });
}

/** All sizes of a text box times a factor. */
export function scale(item, factor) {
    const size = (s) => Math.max(4, Math.min(72, Math.round(s * factor * 10) / 10));
    return { size: size(item.size), paras: item.paras.map((p) => ({ ...p, runs: p.runs.map((r) => (r.s ? { ...r, s: size(r.s) } : r)) })) };
}

const css = (run, fonts) => [
    run.b ? 'font-weight:700' : '', run.i ? 'font-style:italic' : '', run.u ? 'text-decoration:underline' : '',
    run.s ? `font-size:${run.s * 4}pt` : '', run.c ? `color:${run.c}` : '', run.f ? `font-family:${fonts[run.f]}` : '',
].filter(Boolean).join(';');

/** HTML for the canvas. With values the words in {brackets} are filled in, or named when empty; without, they can be edited. */
export function toHtml(paras, fonts, values = null, names = {}) {
    const words = (t) => escapeHtml(values ? t.replace(/\{([a-z_]+)\}/g, (all, key) => values[key] || (names[key] ? `[${names[key]}]` : all)) : t);
    return paras.map((para) => {
        const runs = para.runs.map((run) => {
            const { t, ...rest } = run;
            return `<span data-look='${escapeHtml(JSON.stringify(rest))}' style="${escapeHtml(css(run, fonts))}">${words(t)}</span>`;
        }).join('');
        return `<p data-align="${para.align}" style="text-align:${para.align}">${runs || '<br>'}</p>`;
    }).join('');
}

/** What was typed in the editor, back as data. */
export function fromDom(root) {
    const paras = [];
    let loose = null;
    const read = (node, runs) => {
        if (node.nodeType === 3) {
            const host = node.parentElement?.closest('[data-look]');
            const t = node.data.replace(/[\u00a0\n\r\t]/g, ' ').replace(/\u200b/g, '');
            if (t) runs.push({ ...(host && root.contains(host) ? JSON.parse(host.dataset.look) : {}), t });
            return;
        }
        node.childNodes.forEach((child) => read(child, runs));
    };
    for (const node of root.childNodes) {
        if (node.nodeType === 1 && /^(P|DIV)$/.test(node.tagName)) {
            loose = null;
            const para = { align: node.dataset.align ?? paras.at(-1)?.align ?? 'left', runs: [] };
            read(node, para.runs);
            paras.push(para);
        } else {
            if (!loose) paras.push((loose = { align: paras.at(-1)?.align ?? 'left', runs: [] }));
            read(node, loose.runs);
        }
    }
    return tidy(paras.length ? paras : [{ align: 'left', runs: [] }]);
}

/** Where the cursor or selection is, in letters: [from, to]. */
export function selectionIn(root, selection = window.getSelection()) {
    if (!selection?.rangeCount) return null;
    const range = selection.getRangeAt(0);
    if (!root.contains(range.startContainer) || !root.contains(range.endContainer)) return null;
    const lines = Array.from(root.children);
    const place = (node, offset) => {
        if (node === root) return lines.slice(0, offset).reduce((sum, p) => sum + p.textContent.length + 1, 0) - (offset >= lines.length ? 1 : 0);
        const index = lines.findIndex((p) => p.contains(node));
        if (index < 0) return 0;
        const before = document.createRange();
        before.setStart(lines[index], 0);
        before.setEnd(node, offset);
        return lines.slice(0, index).reduce((sum, p) => sum + p.textContent.length + 1, 0) + before.toString().length;
    };
    return [place(range.startContainer, range.startOffset), place(range.endContainer, range.endOffset)];
}

export function selectIn(root, from, to) {
    const find = (place) => {
        let at = 0;
        for (const line of root.children) {
            const size = line.textContent.length;
            if (place <= at + size) {
                const walker = document.createTreeWalker(line, NodeFilter.SHOW_TEXT);
                let rest = place - at;
                let last = null;
                while (walker.nextNode()) {
                    last = walker.currentNode;
                    if (rest <= last.length) return [last, rest];
                    rest -= last.length;
                }
                return last ? [last, last.length] : [line, 0];
            }
            at += size + 1;
        }
        return [root, root.childNodes.length];
    };
    const range = document.createRange();
    range.setStart(...find(from));
    range.setEnd(...find(to));
    const selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(range);
}
