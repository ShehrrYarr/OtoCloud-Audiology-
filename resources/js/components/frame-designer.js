import { align, around, bounds, cropSide, distribute, nearest, resize, round, snapLines } from './frame/geometry';
import { ICON_OF, itemHtml, itemName, wordsStyle } from './frame/items';
import * as rich from './frame/rich-text';

/**
 * The canvas for a clinic's header and footer (Lab settings, Header & footer).
 *
 * One list of items, each in the header or the footer band, in millimetres from the top left
 * of its band; later ones lie on top. The page between the two bands is shown shorter than it
 * is, because the results are printed there. Saving sends the design to Livewire, which cleans it.
 */
const PX = 96 / 25.4;
const HISTORY = 80;
const SNAP_PX = 6; // how near something must come to a guide line, on the screen
const PHONE = '(max-width: 767.98px)';
const SWATCHES = ['#000000', '#1f2937', '#6b7280', '#ffffff', '#0f4c44', '#0e7c7b', '#123c69', '#2563eb', '#7a1f2b', '#c0392b', '#f05a28', '#9a7b2f'];

const uid = () => 'f' + Math.random().toString(36).slice(2, 10);
const clone = (value) => JSON.parse(JSON.stringify(value));
const clamp = (value, min, max) => Math.max(min, Math.min(max, value));

export default function frameDesigner(config) {
    return {
        w: config.frame.w,
        paperHeight: config.paperHeight,
        heights: { header: 40, footer: 49 },
        items: [],
        ranges: config.ranges,
        maxTotal: config.maxTotal,
        env: { fonts: config.fonts, icons: config.icons, pictures: config.pictures, missing: config.missing, values: config.values, tokens: config.tokens, qr: {} },
        designs: config.designs,
        sel: [],
        editing: null,
        editor: null,
        caret: null,
        zoom: 1,
        whole: false,
        grid: 1,
        showGrid: false,
        guides: true,
        lines: { x: [], y: [] },
        marquee: null,
        act: null,
        hint: '',
        history: [],
        future: [],
        pending: null,
        clip: [],
        dirty: false,
        saving: false,
        uploading: false,
        replacing: null,
        phone: window.matchMedia(PHONE).matches,
        panel: 'add',
        previewHtml: '',
        previewing: false,
        qrTimer: null,
        layerDrag: null,
        swatches: SWATCHES,
        iconOf: ICON_OF,

        init() {
            this.load(config.frame);

            this.onKey = (e) => this.keydown(e);
            this.onPaste = (e) => this.paste(e);
            this.onResize = () => { this.phone = window.matchMedia(PHONE).matches; this.fit(); };
            this.onLeave = (e) => { if (this.dirty) { e.preventDefault(); e.returnValue = ''; } };
            this.onNavigate = (e) => {
                if (this.dirty && !window.confirm('Leave the canvas? Your changes to the header and footer are not saved yet.')) e.preventDefault();
            };
            this.onMove = (e) => this.pointerMove(e);
            this.onUp = (e) => this.pointerUp(e);
            this.onSelection = () => {
                if (!this.editor) return;
                const at = rich.selectionIn(this.editor);
                if (at) this.caret = at;
            };
            window.addEventListener('keydown', this.onKey);
            window.addEventListener('paste', this.onPaste);
            window.addEventListener('resize', this.onResize);
            window.addEventListener('beforeunload', this.onLeave);
            document.addEventListener('livewire:navigate', this.onNavigate);
            document.addEventListener('selectionchange', this.onSelection);

            this.$nextTick(() => this.fit());
            document.fonts?.ready.then(() => this.measureAll());
        },

        destroy() {
            window.removeEventListener('keydown', this.onKey);
            window.removeEventListener('paste', this.onPaste);
            window.removeEventListener('resize', this.onResize);
            window.removeEventListener('beforeunload', this.onLeave);
            document.removeEventListener('livewire:navigate', this.onNavigate);
            document.removeEventListener('selectionchange', this.onSelection);
            this.release();
            clearTimeout(this.qrTimer);
        },

        load(frame) {
            this.heights = { header: frame.header.h, footer: frame.footer.h };
            this.items = ['header', 'footer'].flatMap((band) => clone(frame[band].items).map((i) => ({ rot: 0, op: 1, ...i, band })));
            this.sel = [];
            this.items.filter((i) => i.type === 'qr').forEach((i) => this.loadQr(i.value));
        },

        frame() {
            const band = (key) => ({
                h: this.heights[key],
                items: this.items.filter((i) => i.band === key).map(({ band: _, ...i }) => i),
            });
            return clone({ w: this.w, header: band('header'), footer: band('footer') });
        },

        /* ---------- the page ---------- */

        /** Height shown between the bands. */
        get gap() {
            return this.whole ? this.paperHeight - this.heights.header - this.heights.footer : 30;
        },

        get pageHeight() {
            return this.heights.header + this.gap + this.heights.footer;
        },

        get scale() {
            return PX * this.zoom;
        },

        bandTop(band) {
            return band === 'header' ? 0 : this.heights.header + this.gap;
        },

        fit() {
            const view = this.$refs.view;
            if (!view) return;
            this.zoom = clamp(Math.floor(((view.clientWidth - 76) / (this.w * PX)) * 100) / 100, 0.25, 2);
        },

        setZoom(by) {
            this.zoom = clamp(Math.round((this.zoom + by) * 100) / 100, 0.25, 4);
        },

        wheel(event) {
            if (!event.ctrlKey && !event.metaKey) return;
            event.preventDefault();
            this.setZoom(event.deltaY < 0 ? 0.1 : -0.1);
        },

        itemStyle(i) {
            return `left:${i.x}mm;top:${round(this.bandTop(i.band) + i.y)}mm;width:${i.w}mm;height:${i.h}mm;opacity:${i.op ?? 1};`
                + (i.rot ? `transform:rotate(${i.rot}deg);` : '') + (i.hidden ? 'display:none;' : '');
        },

        /** In screen pixels, so that frames and handles stay thin at any zoom. */
        boxStyle(i) {
            const k = this.scale;
            return `left:${i.x * k}px;top:${(this.bandTop(i.band) + i.y) * k}px;width:${i.w * k}px;height:${i.h * k}px;` + (i.rot ? `transform:rotate(${i.rot}deg);` : '');
        },

        html(i) {
            return itemHtml(i, this.env);
        },

        label(i) {
            return itemName(i, this.env);
        },

        /** An item's box on the whole page, for guides and lining up. */
        pageBox(i) {
            const b = bounds(i);
            return { ...b, y: b.y + this.bandTop(i.band) };
        },

        point(event) {
            const rect = this.$refs.page.getBoundingClientRect();
            return { x: (event.clientX - rect.left) / this.scale, y: (event.clientY - rect.top) / this.scale };
        },

        bandAt(y) {
            return y < this.heights.header + this.gap / 2 ? 'header' : 'footer';
        },

        /* ---------- selection ---------- */

        get selected() {
            return this.items.filter((i) => this.sel.includes(i.id));
        },

        get one() {
            return this.sel.length === 1 ? this.items.find((i) => i.id === this.sel[0]) ?? null : null;
        },

        get movable() {
            return this.selected.filter((i) => !i.locked);
        },

        get texts() {
            return this.movable.filter((i) => i.type === 'text');
        },

        get grouped() {
            return this.selected.length > 1 && this.selected[0].g && this.selected.every((i) => i.g === this.selected[0].g);
        },

        /** Handles that make sense for what is selected. */
        get handles() {
            const i = this.one;
            if (!i || i.locked || this.phone || this.editing) return [];
            return { text: ['e', 'w', 'ne', 'nw', 'se', 'sw'], line: ['e', 'w'], icon: ['ne', 'nw', 'se', 'sw'], qr: ['ne', 'nw', 'se', 'sw'] }[i.type] ?? ['n', 's', 'e', 'w', 'ne', 'nw', 'se', 'sw'];
        },

        withGroup(ids) {
            const groups = new Set(this.items.filter((i) => ids.includes(i.id) && i.g).map((i) => i.g));
            return this.items.filter((i) => ids.includes(i.id) || (i.g && groups.has(i.g))).map((i) => i.id);
        },

        select(ids) {
            this.stopEditing();
            this.endEdit();
            this.sel = this.withGroup([].concat(ids));
        },

        selectAll() {
            this.select(this.items.filter((i) => !i.locked && !i.hidden).map((i) => i.id));
        },

        /* ---------- undo ---------- */

        snapshot() {
            return JSON.stringify({ items: this.items, heights: this.heights });
        },

        remember(state = this.snapshot()) {
            this.history.push(state);
            if (this.history.length > HISTORY) this.history.shift();
            this.future = [];
            this.dirty = true;
        },

        /** Typing in a field, or dragging a slider, is one step: it ends when the field is left. */
        edit(change) {
            if (this.phone) return;
            if (!this.pending) {
                this.remember();
                this.pending = true;
            }
            change();
            this.dirty = true;
        },

        endEdit() {
            this.pending = null;
        },

        /** A change made with one click. */
        step(change) {
            if (this.phone) return;
            this.stopEditing();
            this.endEdit();
            this.remember();
            change();
        },

        restore(state) {
            this.stopEditing(false);
            const { items, heights } = JSON.parse(state);
            this.items = items;
            this.heights = heights;
            this.sel = this.sel.filter((id) => items.some((i) => i.id === id));
            this.dirty = true;
        },

        undo() {
            if (this.editing) this.stopEditing();
            if (!this.history.length) return;
            this.endEdit();
            this.future.push(this.snapshot());
            this.restore(this.history.pop());
        },

        redo() {
            if (!this.future.length) return;
            this.endEdit();
            this.history.push(this.snapshot());
            this.restore(this.future.pop());
        },

        /* ---------- adding ---------- */

        make(kind, arg = null) {
            const text = (t, size, extra = {}, w = 70) => ({
                type: 'text', w, h: size * 0.44, font: 'cambria', size, color: '#1f2937', line: 1.25, paras: [{ align: 'left', runs: [{ t, ...extra }] }],
            });
            const box = { fill: '#e6f4f3', stroke: null, sw: 0.4, dash: 'solid', radius: 0 };
            switch (kind) {
                case 'title': return text('Title', 20, { b: true }, 90);
                case 'subtitle': return text('Subtitle', 13, { b: true }, 80);
                case 'body': return text('Write your text here', 9);
                case 'token': return text({ page: 'Page {page} of {pages}', phone: 'Tel: {phone}' }[arg] ?? `{${arg}}`, arg === 'clinic' ? 18 : 9, arg === 'clinic' || arg === 'signatory' ? { b: true } : {}, arg === 'clinic' ? 120 : 60);
                case 'image': return { type: 'image', src: arg, w: 35, h: 20, crop: [0, 0, 0, 0], radius: 0, flip: false };
                case 'rect': return { type: 'rect', w: 40, h: 15, ...box };
                case 'ellipse': return { type: 'ellipse', w: 20, h: 20, ...box };
                case 'line': return { type: 'line', w: 100, h: 2, color: '#1f2937', sw: 0.4, dash: 'solid' };
                case 'icon': return { type: 'icon', icon: arg, w: 6, h: 6, color: '#1f2937' };
                case 'qr': return { type: 'qr', value: '', w: 22, h: 22, color: '#000000' };
            }
            return null;
        },

        /** Puts something new on the page: where it was dropped, or in the middle of the header. */
        add(kind, arg = null, at = null, extra = {}) {
            const made = this.phone ? null : this.make(kind, arg);
            if (!made) return null;
            const item = { id: uid(), rot: 0, op: 1, ...made, ...extra };
            const band = at ? this.bandAt(at.y) : this.one?.band ?? 'header';
            const near = this.items.length % 6;
            item.band = band;
            item.x = round(at ? at.x - item.w / 2 : (this.w - item.w) / 2 + near * 2);
            item.y = round(at ? at.y - this.bandTop(band) - item.h / 2 : clamp((this.heights[band] - item.h) / 2 + near, 0, 90));
            this.step(() => {
                this.items.push(item);
                this.settle(item);
            });
            this.sel = [item.id];
            this.panel = this.panel === 'designs' ? 'add' : this.panel;
            if (item.type === 'text') this.$nextTick(() => this.measure(item.id));
            return this.items.at(-1);
        },

        paletteDrag(event, kind, arg = null) {
            event.dataTransfer.setData('application/x-oto-frame', JSON.stringify([kind, arg]));
            event.dataTransfer.effectAllowed = 'copy';
        },

        drop(event) {
            const at = this.point(event);
            const files = Array.from(event.dataTransfer.files ?? []).filter((f) => f.type.startsWith('image/'));
            if (files.length) return this.addPictures(files, at);
            try {
                const [kind, arg] = JSON.parse(event.dataTransfer.getData('application/x-oto-frame'));
                this.add(kind, arg, at);
            } catch { /* something else was dropped */ }
        },

        /* ---------- pictures ---------- */

        async addPictures(files, at = null) {
            for (const file of files) {
                const picture = await this.upload(file);
                if (!picture) continue;
                const w = Math.min(45, 25 * picture.ratio);
                this.add('image', picture.path, at, { w: round(w), h: round(w / picture.ratio) });
                if (at) at = { x: at.x + 5, y: at.y + 5 };
            }
        },

        async replacePicture(files) {
            const item = this.one;
            const picture = files[0] && item?.type === 'image' ? await this.upload(files[0]) : null;
            if (!picture) return;
            this.step(() => {
                const w = Math.min(item.w, item.h * picture.ratio);
                Object.assign(item, { src: picture.path, crop: [0, 0, 0, 0], w: round(w), h: round(w / picture.ratio) });
            });
        },

        async upload(file) {
            if (this.phone) return null;
            this.uploading = true;
            try {
                await new Promise((done, fail) => this.$wire.upload('picture', file, done, () => fail(new Error('upload'))));
                const picture = await this.$wire.storePicture();
                if (!picture?.path) return null;
                this.env.pictures[picture.path] = picture.url;
                return picture;
            } catch {
                window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'This picture could not be added. Use a PNG or JPG of at most 4 MB.', type: 'danger' } }));
                return null;
            } finally {
                this.uploading = false;
            }
        },

        isOwnPicture(i) {
            return i?.type === 'image' && !!i.src && !this.env.missing[i.src];
        },

        uncrop() {
            const i = this.one;
            this.step(() => {
                const [l, t, r, b] = i.crop;
                const w = i.w / (1 - l - r);
                const h = i.h / (1 - t - b);
                const fit = Math.min(1, this.w / w, 90 / h);
                Object.assign(i, { crop: [0, 0, 0, 0], w: round(w * fit), h: round(h * fit) });
                this.settle(i);
            });
        },

        /* ---------- QR codes ---------- */

        setQr(value) {
            const item = this.one;
            this.edit(() => (item.value = value));
            clearTimeout(this.qrTimer);
            this.qrTimer = setTimeout(() => this.loadQr(value), 300);
        },

        async loadQr(value) {
            if (!value || this.env.qr[value] !== undefined) return;
            const qr = await this.$wire.qr(value);
            this.env.qr = { ...this.env.qr, [value]: qr };
        },

        /* ---------- keeping items on the paper ---------- */

        room(band) {
            const other = band === 'header' ? 'footer' : 'header';
            return Math.min(this.ranges[band][1], this.maxTotal - this.heights[other]);
        },

        /** Inside its band; a band that is too low for it becomes higher, as far as it can. */
        settle(i) {
            let b = bounds(i);
            if (b.h > this.heights[i.band]) {
                this.heights[i.band] = Math.min(this.room(i.band), Math.ceil(b.h));
            }
            i.x = round(i.x + clamp(b.x, 0, Math.max(0, this.w - b.w)) - b.x);
            i.y = round(i.y + clamp(b.y, 0, Math.max(0, this.heights[i.band] - b.h)) - b.y);
        },

        /** The lowest a band can be without cutting something off. */
        least(band) {
            const ends = this.items.filter((i) => i.band === band).map((i) => bounds(i)).map((b) => (band === 'header' ? b.y + b.h : this.heights.footer - b.y));
            return Math.max(this.ranges[band][0], Math.ceil(Math.max(0, ...ends) * 10 - 0.5) / 10);
        },

        setHeight(band, mm) {
            const before = this.heights[band];
            const to = round(clamp(Number(mm) || before, Math.min(before, this.least(band)), this.room(band)), 0.5);
            // The footer hangs on the bottom of the paper, so its items move with that edge.
            if (band === 'footer') this.items.filter((i) => i.band === 'footer').forEach((i) => (i.y = round(i.y + to - before)));
            this.heights[band] = to;
        },

        /* ---------- pointer ---------- */

        grab(event, i) {
            if (event.button !== 0 || this.editing === i.id) return;
            if (i.locked) return this.grabPage(event);
            event.preventDefault();
            event.stopPropagation();
            this.$refs.view.focus({ preventScroll: true });
            const add = event.shiftKey || event.ctrlKey || event.metaKey;
            if (add) {
                const ids = this.withGroup([i.id]);
                const on = this.sel.includes(i.id);
                this.select(on ? this.sel.filter((id) => !ids.includes(id)) : [...this.sel, ...ids]);
                if (on) return;
            } else if (!this.sel.includes(i.id)) {
                this.select(i.id);
            } else {
                this.stopEditing();
            }
            if (this.phone || !this.movable.length) return;
            const state = this.snapshot();
            if (event.altKey) this.copyInPlace();
            this.begin(event, 'move', { state, copied: event.altKey });
        },

        grabPage(event) {
            if (event.button !== 0) return;
            this.$refs.view.focus({ preventScroll: true });
            event.preventDefault();
            const keep = event.shiftKey ? [...this.sel] : [];
            this.select(keep);
            const from = this.point(event);
            this.begin(event, 'marquee', { from, keep });
        },

        grabHandle(event, handle) {
            if (event.button !== 0 || !this.one) return;
            event.preventDefault();
            event.stopPropagation();
            this.begin(event, handle === 'turn' ? 'turn' : 'resize', { handle, state: this.snapshot() });
        },

        grabEdge(event, band) {
            if (event.button !== 0 || this.phone) return;
            event.preventDefault();
            event.stopPropagation();
            this.stopEditing();
            this.begin(event, 'edge', { band, height: this.heights[band], state: this.snapshot() });
        },

        begin(event, mode, extra) {
            this.release();
            this.endEdit();
            const moving = this.movable;
            const others = this.items.filter((i) => !moving.includes(i) && !i.hidden);
            const top = this.bandTop('footer');
            this.act = {
                mode, ...extra, px: event.clientX, py: event.clientY, moved: false,
                origin: moving.map((i) => ({ ...clone(i), box: this.pageBox(i) })),
                lines: snapLines(others.map((i) => this.pageBox(i)), {
                    x: [0, 10, this.w / 2, this.w - 10, this.w],
                    y: [0, this.heights.header / 2, this.heights.header, top, top + this.heights.footer / 2, top + this.heights.footer],
                }),
            };
            window.addEventListener('pointermove', this.onMove);
            window.addEventListener('pointerup', this.onUp);
            window.addEventListener('pointercancel', this.onUp);
        },

        release() {
            window.removeEventListener('pointermove', this.onMove);
            window.removeEventListener('pointerup', this.onUp);
            window.removeEventListener('pointercancel', this.onUp);
            this.act = null;
            this.marquee = null;
            this.hint = '';
            this.lines = { x: [], y: [] };
        },

        onGrid(value) {
            return this.grid > 0 ? round(value, this.grid) : round(value, 0.1);
        },

        pointerMove(event) {
            const a = this.act;
            if (!a) return;
            if (!a.moved && Math.hypot(event.clientX - a.px, event.clientY - a.py) < 3) return;
            a.moved = true;
            const dx = (event.clientX - a.px) / this.scale;
            const dy = (event.clientY - a.py) / this.scale;
            const free = event.ctrlKey || event.metaKey; // without snapping
            ({ move: this.dragMove, resize: this.dragResize, turn: this.dragTurn, edge: this.dragEdge, marquee: this.dragMarquee })[a.mode].call(this, dx, dy, event, free);
        },

        dragMove(dx, dy, event, free) {
            const a = this.act;
            if (event.shiftKey) Math.abs(dx) > Math.abs(dy) ? (dy = 0) : (dx = 0);
            const box = around(a.origin.map((o) => o.box));
            const reach = SNAP_PX / this.scale;
            const on = this.guides && !free;
            const gx = on ? nearest([box.x + dx, box.x + box.w / 2 + dx, box.x + box.w + dx], a.lines.x, reach) : { hit: false };
            const gy = on ? nearest([box.y + dy, box.y + box.h / 2 + dy, box.y + box.h + dy], a.lines.y, reach) : { hit: false };
            dx = gx.hit ? dx + gx.by : free ? dx : this.onGrid(box.x + dx) - box.x;
            dy = gy.hit ? dy + gy.by : free ? dy : this.onGrid(box.y + dy) - box.y;
            dx = clamp(dx, -box.x, Math.max(-box.x, this.w - box.w - box.x));
            dy = clamp(dy, -box.y, Math.max(-box.y, this.pageHeight - box.h - box.y));
            this.lines = { x: gx.hit ? gx.at : [], y: gy.hit ? gy.at : [] };
            this.hint = `${round(box.x + dx, 0.1)} · ${round(box.y + dy - this.bandTop(this.bandAt(box.y + dy + box.h / 2)), 0.1)} mm`;
            for (const o of a.origin) {
                const i = this.items.find((x) => x.id === o.id);
                i.x = round(o.x + dx);
                i.y = round(o.y + dy);
            }
        },

        dragResize(dx, dy, event, free) {
            const a = this.act;
            const o = a.origin[0];
            const i = this.one;
            if (!i || !o) return;
            const h = a.handle;
            const corner = h.length === 2;
            if (!i.rot && !free) {
                const left = o.x + (h.includes('e') ? o.w : 0);
                const top = this.bandTop(o.band) + o.y + (h.includes('s') ? o.h : 0);
                const reach = SNAP_PX / this.scale;
                const gx = this.guides && /[ew]/.test(h) ? nearest([left + dx], a.lines.x, reach) : { hit: false };
                const gy = this.guides && /[ns]/.test(h) ? nearest([top + dy], a.lines.y, reach) : { hit: false };
                this.lines = { x: gx.hit ? gx.at : [], y: gy.hit ? gy.at : [] };
                if (/[ew]/.test(h)) dx = gx.hit ? dx + gx.by : this.onGrid(left + dx) - left;
                if (/[ns]/.test(h)) dy = gy.hit ? dy + gy.by : this.onGrid(top + dy) - top;
            }
            if (this.isOwnPicture(i) && !corner) {
                Object.assign(i, cropSide(o, h, dx, dy));
            } else {
                const keeps = corner && (['text', 'icon', 'qr'].includes(i.type) || this.isOwnPicture(i) ? true : event.shiftKey);
                const box = resize(o, h, dx, dy, { ratio: keeps, min: i.type === 'text' ? 5 : 2, maxW: this.w, maxH: this.room(i.band) });
                Object.assign(i, box);
                if (i.type === 'text') {
                    if (corner) Object.assign(i, rich.scale(o, box.w / o.w));
                    this.$nextTick(() => this.measure(i.id, h.includes('n') ? o.y + o.h : null));
                }
            }
            this.hint = `${round(i.w, 0.1)} × ${round(i.h, 0.1)} mm`;
        },

        dragTurn(dx, dy, event) {
            const i = this.one;
            const at = this.point(event);
            const deg = (Math.atan2(at.y - this.bandTop(i.band) - i.y - i.h / 2, at.x - i.x - i.w / 2) * 180) / Math.PI + 90;
            let to = Math.round(((deg + 540) % 360) - 180);
            const quarter = Math.round(to / 45) * 45;
            if (event.shiftKey) to = Math.round(to / 15) * 15;
            else if (Math.abs(to - quarter) < 4) to = quarter;
            i.rot = to === -180 ? 180 : to;
            this.hint = `${i.rot}°`;
        },

        dragEdge(dx, dy) {
            const a = this.act;
            this.setHeight(a.band, a.height + (a.band === 'header' ? dy : -dy));
            this.hint = `${this.heights[a.band]} mm`;
        },

        dragMarquee(dx, dy, event) {
            const { from, keep } = this.act;
            const to = this.point(event);
            const box = around([{ ...from, w: 0, h: 0 }, { ...to, w: 0, h: 0 }]);
            this.marquee = box;
            const hit = this.items.filter((i) => {
                if (i.locked || i.hidden) return false;
                const b = this.pageBox(i);
                return b.x < box.x + box.w && b.x + b.w > box.x && b.y < box.y + box.h && b.y + b.h > box.y;
            }).map((i) => i.id);
            this.sel = this.withGroup([...new Set([...keep, ...hit])]);
        },

        pointerUp(event) {
            const a = this.act;
            this.release();
            if (!a?.moved || a.mode === 'marquee') {
                if (a?.copied && !a.moved) this.restore(a.state);
                return;
            }
            if (event.type !== 'pointercancel') this.remember(a.state);
            if (a.mode === 'edge') return;
            for (const o of a.origin) {
                const i = this.items.find((x) => x.id === o.id);
                if (!i) continue;
                if (a.mode === 'move') {
                    const box = this.pageBox(i);
                    const top = this.bandTop(i.band) + i.y;
                    const band = this.bandAt(box.y + box.h / 2);
                    i.band = band;
                    i.y = round(top - this.bandTop(band));
                }
                this.settle(i);
            }
        },

        /* ---------- keyboard ---------- */

        keydown(event) {
            if (!this.$root.isConnected || this.phone || this.previewing) return;
            const mod = event.ctrlKey || event.metaKey;
            const key = event.key.toLowerCase();
            if (mod && key === 's') { event.preventDefault(); this.save(); return; }
            if (this.editing && event.target === this.editor) {
                if (key === 'escape') { event.preventDefault(); this.stopEditing(); }
                if (mod && ['b', 'i', 'u'].includes(key)) { event.preventDefault(); this.toggleText(key); }
                return;
            }
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName) || event.target?.isContentEditable) return;
            if (document.querySelector('.modal.show, .swal2-container')) return;

            const does = mod ? {
                z: () => (event.shiftKey ? this.redo() : this.undo()), y: () => this.redo(), a: () => this.selectAll(), c: () => this.copy(),
                x: () => { this.copy(); this.remove(); }, d: () => this.duplicate(), g: () => (event.shiftKey ? this.ungroup() : this.group()),
                b: () => this.toggleText('b'), i: () => this.toggleText('i'), u: () => this.toggleText('u'),
                ']': () => this.reorder(1), '[': () => this.reorder(-1),
            }[key] : {
                delete: () => this.remove(), backspace: () => this.remove(), escape: () => this.select([]),
                enter: () => this.one?.type === 'text' && this.startEditing(this.one),
            }[key];
            if (does) {
                event.preventDefault();
                does();
                return;
            }
            const by = { arrowleft: [-1, 0], arrowright: [1, 0], arrowup: [0, -1], arrowdown: [0, 1] }[key];
            if (by && this.movable.length) {
                event.preventDefault();
                this.nudge(...by.map((n) => n * (event.shiftKey ? 5 : event.altKey ? 0.1 : 1)));
            }
        },

        nudge(dx, dy) {
            this.edit(() => {
                const box = around(this.movable.map((i) => bounds(i)));
                const low = Math.min(...this.movable.map((i) => this.heights[i.band]));
                dx = clamp(dx, -box.x, this.w - box.x - box.w);
                dy = clamp(dy, -box.y, low - box.y - box.h);
                this.movable.forEach((i) => { i.x = round(i.x + dx); i.y = round(i.y + dy); });
            });
        },

        /* ---------- copy, delete, order ---------- */

        /** Copies get their own numbers, and groups of copies are groups of their own. */
        fresh(items, shift = 0) {
            const groups = {};
            return clone(items).map((i) => ({
                ...i, id: uid(), x: round(i.x + shift), y: round(i.y + shift), ...(i.g ? { g: (groups[i.g] ??= uid()) } : {}),
            }));
        },

        copy() {
            if (this.selected.length) this.clip = clone(this.selected);
        },

        insert(copies) {
            this.items.push(...copies);
            this.sel = copies.map((i) => i.id);
            this.selected.forEach((i) => this.settle(i));
        },

        duplicate() {
            if (this.selected.length) this.step(() => this.insert(this.fresh(this.selected, 4)));
        },

        copyInPlace() {
            const copies = this.fresh(this.movable);
            this.items.push(...copies);
            this.sel = copies.map((i) => i.id);
        },

        paste(event) {
            if (!this.$root.isConnected || this.phone || this.previewing) return;
            if (this.editing && event.target.closest?.('[contenteditable]')) {
                event.preventDefault();
                // Without the looks of the program it was copied from.
                document.execCommand('insertText', false, event.clipboardData.getData('text/plain').replace(/\r/g, ''));
                return;
            }
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName)) return;
            const files = Array.from(event.clipboardData?.files ?? []).filter((f) => f.type.startsWith('image/'));
            if (files.length) {
                event.preventDefault();
                this.addPictures(files);
            } else if (this.clip.length) {
                event.preventDefault();
                this.step(() => this.insert(this.fresh(this.clip, 4)));
                this.clip = clone(this.selected);
            }
        },

        remove() {
            if (!this.movable.length) return;
            const ids = this.movable.map((i) => i.id);
            this.step(() => (this.items = this.items.filter((i) => !ids.includes(i.id))));
            this.sel = [];
        },

        /** One layer up or down, or to the front or back with Infinity. Order matters only within a band. */
        reorder(by) {
            if (!this.movable.length) return;
            this.step(() => {
                const ids = this.movable.map((i) => i.id);
                const list = [...this.items];
                const mine = list.filter((i) => ids.includes(i.id));
                const rest = list.filter((i) => !ids.includes(i.id));
                let at = list.slice(0, list.indexOf(by > 0 ? mine.at(-1) : mine[0])).filter((i) => !ids.includes(i.id)).length;
                if (!Number.isFinite(by)) at = by > 0 ? rest.length : 0;
                else {
                    // Past the next one in the same band.
                    const next = by > 0 ? rest.findIndex((i, n) => n >= at && i.band === mine[0].band) + 1 : rest.slice(0, at).findLastIndex((i) => i.band === mine[0].band);
                    if (by > 0 ? next > 0 : next >= 0) at = next;
                }
                rest.splice(at, 0, ...mine);
                this.items = rest;
            });
        },

        group() {
            if (this.selected.length < 2) return;
            const g = uid();
            this.step(() => this.selected.forEach((i) => (i.g = g)));
        },

        ungroup() {
            this.step(() => this.selected.forEach((i) => delete i.g));
        },

        toggle(item, key) {
            const ids = item ? [item.id] : this.sel;
            const list = this.items.filter((i) => ids.includes(i.id));
            const on = !list.every((i) => i[key]);
            this.step(() => list.forEach((i) => (on ? (i[key] = true) : delete i[key])));
        },

        /* ---------- lining up ---------- */

        align(where) {
            const list = this.movable;
            if (!list.length) return;
            const boxes = list.map((i) => this.pageBox(i));
            // One item, or one group, lines up with the page; several with each other.
            const alone = list.length === 1 || this.grouped;
            const band = list[0].band;
            const area = alone ? { x: 10, y: this.bandTop(band), w: this.w - 20, h: this.heights[band] } : around(boxes);
            const moves = alone ? list.map(() => align([around(boxes)], area, where)[0]) : align(boxes, area, where);
            const start = around(boxes);
            this.step(() => list.forEach((i, n) => {
                const from = alone ? start : boxes[n];
                if (moves[n].x !== undefined) i.x = round(i.x + moves[n].x - from.x);
                if (moves[n].y !== undefined) i.y = round(i.y + moves[n].y - from.y);
                this.settle(i);
            }));
        },

        spread(axis) {
            const list = this.movable;
            if (list.length < 3) return;
            const boxes = list.map((i) => this.pageBox(i));
            const at = distribute(boxes, axis);
            this.step(() => list.forEach((i, n) => (i[axis] = round(i[axis] + at[n] - boxes[n][axis]))));
        },

        setGeometry(key, value) {
            const i = this.one;
            const v = Number(value);
            if (!i || i.locked || value === '' || !Number.isFinite(v)) return;
            this.step(() => {
                if (key === 'w' || key === 'h') {
                    const to = clamp(v, 1, key === 'w' ? this.w : this.room(i.band));
                    const ratio = i.w / i.h;
                    const keeps = ['icon', 'qr'].includes(i.type) || this.isOwnPicture(i);
                    i[key] = round(to);
                    if (keeps) key === 'w' ? (i.h = round(to / ratio)) : (i.w = round(to * ratio));
                } else {
                    i[key] = key === 'rot' ? clamp(Math.round(v), -180, 180) : round(v);
                }
                this.settle(i);
            });
            if (i.type === 'text') this.$nextTick(() => this.measure(i.id));
        },

        /* ---------- looks ---------- */

        set(key, value) {
            this.edit(() => this.movable.forEach((i) => { if (key === 'op' || key in i) i[key] = value; }));
        },

        get colours() {
            const used = this.items.flatMap((i) => [i.color, i.fill, i.stroke, ...(i.paras ?? []).flatMap((p) => p.runs.map((r) => r.c))]).filter(Boolean);
            return [...new Set([...SWATCHES, ...used])].slice(0, 24);
        },

        /* ---------- text ---------- */

        startEditing(i) {
            if (i.type !== 'text' || i.locked || this.phone || this.editing === i.id) return;
            this.select([]);
            this.sel = [i.id];
            this.act = null;
            this.editing = i.id;
            this.pending = { text: this.snapshot(), was: JSON.stringify(i.paras) };
            this.caret = null;
        },

        /** The element in which the words are typed. */
        openEditor(el, i) {
            this.editor = el;
            el.innerHTML = rich.toHtml(i.paras, this.env.fonts);
            try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch { /* not needed everywhere */ }
            el.focus({ preventScroll: true });
            rich.selectIn(el, 0, rich.length(i.paras));
        },

        typed() {
            const i = this.items.find((x) => x.id === this.editing);
            if (!i || !this.editor) return;
            i.paras = rich.fromDom(this.editor);
            this.dirty = true;
            this.measure(i.id);
        },

        stopEditing(keep = true) {
            if (!this.editing) return;
            const i = this.items.find((x) => x.id === this.editing);
            const { text, was } = this.pending ?? {};
            this.pending = null;
            this.editing = null;
            this.editor = null;
            this.caret = null;
            if (!keep || !i) return;
            if (!rich.plain(i.paras).trim()) {
                this.items = this.items.filter((x) => x.id !== i.id);
                this.sel = [];
            }
            if (text && JSON.stringify(i.paras) !== was) this.remember(text);
            this.$nextTick(() => this.measure(i.id));
        },

        /** The words chosen in the editor, or null for the whole text box. */
        get chosen() {
            return this.editing && this.caret && this.caret[0] !== this.caret[1] ? this.caret : null;
        },

        get look() {
            const i = this.texts[0];
            if (!i) return {};
            const [from, to] = this.chosen ?? [0, rich.length(i.paras)];
            const paras = rich.parasBetween(i.paras, from, to);
            return { ...rich.styleOf(i.paras, from, to, i), align: i.paras[paras[0]]?.align ?? 'left', line: i.line };
        },

        /** s size, c colour, f font, b bold, i italic, u underlined: for the chosen words, or for everything. */
        setText(patch) {
            const change = () => this.texts.forEach((i) => {
                if (this.chosen) {
                    i.paras = rich.style(i.paras, ...this.chosen, patch);
                } else {
                    for (const [key, value] of Object.entries(patch)) {
                        const own = { s: 'size', c: 'color', f: 'font' }[key];
                        if (own) i[own] = value;
                        i.paras = rich.style(i.paras, 0, rich.length(i.paras), { [key]: own ? null : value });
                    }
                }
            });
            this.changeText(change);
        },

        toggleText(key) {
            this.setText({ [key]: !this.look[key] });
        },

        setAlign(align) {
            this.changeText(() => this.texts.forEach((i) => {
                const lines = this.editing && this.caret ? rich.parasBetween(i.paras, ...this.caret) : i.paras.map((_, n) => n);
                i.paras = i.paras.map((p, n) => (lines.includes(n) ? { ...p, align } : p));
            }));
        },

        changeText(change) {
            if (!this.texts.length) return;
            if (this.editing) {
                change();
                this.dirty = true;
                this.redraw();
            } else {
                this.step(change);
            }
            this.$nextTick(() => this.texts.forEach((i) => this.measure(i.id)));
        },

        /** Draws the editor again after a change of looks, with the same words chosen. */
        redraw() {
            const i = this.items.find((x) => x.id === this.editing);
            const at = this.caret;
            this.editor.innerHTML = rich.toHtml(i.paras, this.env.fonts);
            if (!at) return;
            const inField = ['INPUT', 'SELECT'].includes(document.activeElement?.tagName);
            if (!inField) {
                this.editor.focus({ preventScroll: true });
                rich.selectIn(this.editor, ...at);
            }
            this.caret = at;
        },

        /** Puts a word that is filled in when printing at the cursor, or adds it as a new text. */
        insertToken(key) {
            if (!this.editing) return this.add('token', key);
            this.editor.focus({ preventScroll: true });
            if (this.caret) rich.selectIn(this.editor, ...this.caret);
            document.execCommand('insertText', false, `{${key}}`);
        },

        wordsStyle(i) {
            return wordsStyle(i, this.env);
        },

        /** A text box is as high as its words. */
        measure(id, bottom = null) {
            const i = this.items.find((x) => x.id === id);
            const el = this.$refs.page?.querySelector(`[data-item="${CSS.escape(id)}"] .fr-words`);
            if (!i || !el || !el.offsetHeight) return;
            const h = round(el.offsetHeight / 4 / PX);
            if (Math.abs(h - i.h) < 0.05 && bottom === null) return;
            i.h = h;
            if (bottom !== null) i.y = round(bottom - h);
            if (!this.act) this.settle(i);
        },

        measureAll() {
            const dirty = this.dirty;
            this.items.filter((i) => i.type === 'text').forEach((i) => this.measure(i.id));
            this.dirty = dirty;
        },

        /* ---------- layers ---------- */

        layers(band) {
            return this.items.filter((i) => i.band === band).reverse();
        },

        rename(i, name) {
            const to = name.trim().slice(0, 40);
            if (to === (i.name ?? '') || to === this.label(i)) return;
            this.step(() => (to ? (i.name = to) : delete i.name));
        },

        /** Dropped on another layer: takes its place. */
        layerDrop(target) {
            const moving = this.items.find((i) => i.id === this.layerDrag);
            this.layerDrag = null;
            if (!moving || moving.id === target.id || moving.band !== target.band) return;
            this.step(() => {
                const from = this.items.indexOf(moving);
                const to = this.items.indexOf(target);
                const list = [...this.items];
                list.splice(from, 1);
                list.splice(to, 0, moving);
                this.items = list;
            });
        },

        /* ---------- designs, preview, save ---------- */

        async useDesign(key) {
            const design = this.designs[key];
            if (!design || this.phone) return;
            if (this.items.length) {
                const ok = await window.otoConfirm(`Use the design "${design.label}"?`, 'It takes the place of everything on the canvas. You can undo this, and nothing changes on your reports until you save.', 'Use design');
                if (!ok) return;
            }
            this.step(() => this.load(design.frame));
            this.$nextTick(() => this.measureAll());
        },

        async preview() {
            this.stopEditing();
            this.previewing = true;
            this.previewHtml = '';
            try {
                this.previewHtml = await this.$wire.preview(this.frame());
            } catch {
                this.previewing = false;
            }
        },

        async save() {
            if (this.saving || this.phone) return;
            this.stopEditing();
            this.saving = true;
            const sent = this.snapshot();
            try {
                const saved = await this.$wire.save(this.frame());
                if (saved && sent === this.snapshot()) this.dirty = false;
            } finally {
                this.saving = false;
            }
        },
    };
}
