/**
 * Drag-and-drop report designer (A4 canvas in millimetres).
 *
 * The layout lives here while editing; block contents are rendered by the
 * server ($wire.renderBlocks) with the same Blade views as the print preview,
 * so what you see is what prints. Saving sends the layout back to Livewire,
 * which validates and normalises it.
 */
const PX_PER_MM = 96 / 25.4;
const MARGIN = 10;
const HISTORY_LIMIT = 60;

const uid = () => 'b' + Math.random().toString(36).slice(2, 10);
const clone = (value) => JSON.parse(JSON.stringify(value));
const round = (value) => Math.round(value * 10) / 10;
const PHONE_QUERY = '(max-width: 767.98px)';

export default function reportDesigner(config) {
    return {
        layout: clone(config.layout),
        catalog: config.catalog,
        readOnly: config.readOnly,
        // Phones get a view-only designer: dragging blocks with a finger on a 360px screen isn't workable.
        phone: window.matchMedia(PHONE_QUERY).matches,
        name: config.name,
        description: config.description ?? '',
        pageIndex: 0,
        selectedId: null,
        zoom: 1,
        snap: 1,
        showGrid: true,
        html: {},
        frameHtml: '', // the lab's header and footer, drawn behind the blocks
        loading: {},
        dirty: false,
        saving: false,
        history: [],
        future: [],
        drag: null,
        pending: null, // an option edit is in progress (see setOption)
        renderTimers: {},

        init() {
            // Stored layouts only carry options that differ from the defaults; fill in the rest for the properties panel.
            for (const page of this.layout.pages) {
                for (const block of page.blocks) {
                    block.options = { ...this.defaults(block.type), ...block.options };
                }
            }

            this.onKey = (event) => this.keydown(event);
            window.addEventListener('keydown', this.onKey);

            this.onResize = () => {
                this.phone = window.matchMedia(PHONE_QUERY).matches;
                if (this.phone) this.selectedId = null;
                this.fit();
            };
            window.addEventListener('resize', this.onResize);

            this.onBeforeUnload = (event) => {
                if (this.dirty) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            };
            window.addEventListener('beforeunload', this.onBeforeUnload);

            // Leaving through wire:navigate with unsaved changes asks first.
            this.onNavigate = (event) => {
                if (this.dirty && !window.confirm('Leave the designer? Unsaved changes to this template will be lost.')) {
                    event.preventDefault();
                }
            };
            document.addEventListener('livewire:navigate', this.onNavigate);

            this.$nextTick(() => this.fit());
            this.renderPage();
        },

        destroy() {
            window.removeEventListener('keydown', this.onKey);
            window.removeEventListener('resize', this.onResize);
            window.removeEventListener('beforeunload', this.onBeforeUnload);
            document.removeEventListener('livewire:navigate', this.onNavigate);
            this.endDrag();
        },

        /* ---------- geometry ---------- */

        get pageSize() {
            return this.layout.orientation === 'landscape' ? [297, 210] : [210, 297];
        },

        get page() {
            return this.layout.pages[this.pageIndex];
        },

        get selected() {
            return this.page?.blocks.find((b) => b.id === this.selectedId) ?? null;
        },

        /** No edits: a built-in template, or a phone. */
        get locked() {
            return this.readOnly || this.phone;
        },

        get scale() {
            return PX_PER_MM * this.zoom;
        },

        fit() {
            const viewport = this.$refs.viewport;
            if (!viewport) return;
            const [pw] = this.pageSize;
            const gutter = this.phone ? 16 : 48;
            const fitted = (viewport.clientWidth - gutter) / (pw * PX_PER_MM);
            this.zoom = Math.max(this.phone ? 0.2 : 0.4, Math.min(1.6, this.phone ? Math.floor(fitted * 100) / 100 : round(fitted)));
        },

        setZoom(delta) {
            this.zoom = Math.max(0.4, Math.min(2, round(this.zoom + delta)));
        },

        snapValue(value) {
            return this.snap > 0 ? Math.round(value / this.snap) * this.snap : round(value);
        },

        blockStyle(block) {
            return `left:${block.x}mm;top:${block.y}mm;width:${block.w}mm;height:${block.h}mm;`;
        },

        label(block) {
            return this.catalog[block.type]?.label ?? block.type;
        },

        /* ---------- history ---------- */

        remember() {
            this.history.push(JSON.stringify({ layout: this.layout, pageIndex: this.pageIndex }));
            if (this.history.length > HISTORY_LIMIT) this.history.shift();
            this.future = [];
            this.dirty = true;
        },

        restore(snapshot) {
            const state = JSON.parse(snapshot);
            this.layout = state.layout;
            this.pageIndex = Math.min(state.pageIndex, this.layout.pages.length - 1);
            if (!this.selected) this.selectedId = null;
            this.dirty = true;
            this.renderPage();
        },

        undo() {
            if (!this.history.length) return;
            this.future.push(JSON.stringify({ layout: this.layout, pageIndex: this.pageIndex }));
            this.restore(this.history.pop());
        },

        redo() {
            if (!this.future.length) return;
            this.history.push(JSON.stringify({ layout: this.layout, pageIndex: this.pageIndex }));
            this.restore(this.future.pop());
        },

        /* ---------- blocks ---------- */

        defaults(type) {
            const options = {};
            for (const [key, schema] of Object.entries(this.catalog[type].options)) {
                options[key] = clone(schema.default ?? null);
            }
            return options;
        },

        addBlock(type, x = null, y = null) {
            if (this.locked || !this.catalog[type]) return;
            const [pw, ph] = this.pageSize;
            const def = this.catalog[type];
            const w = Math.min(def.w, pw - 2 * MARGIN);
            const h = Math.min(def.h, ph - 2 * MARGIN);
            const offset = (this.page.blocks.length % 8) * 4;

            this.remember();
            const block = {
                id: uid(),
                type,
                x: this.clampX(x ?? MARGIN + offset, w),
                y: this.clampY(y ?? MARGIN + 30 + offset, h),
                w,
                h,
                options: this.defaults(type),
            };
            this.page.blocks.push(block);
            this.selectedId = block.id;
            this.render([block]);
        },

        clampX(x, w) {
            return round(Math.max(0, Math.min(this.pageSize[0] - w, x)));
        },

        clampY(y, h) {
            return round(Math.max(0, Math.min(this.pageSize[1] - h, y)));
        },

        remove() {
            if (this.locked || !this.selected) return;
            this.remember();
            this.page.blocks = this.page.blocks.filter((b) => b.id !== this.selectedId);
            this.selectedId = null;
        },

        duplicate() {
            if (this.locked || !this.selected) return;
            this.remember();
            const source = this.selected;
            const copy = { ...clone(source), id: uid() };
            copy.x = this.clampX(copy.x + 5, copy.w);
            copy.y = this.clampY(copy.y + 5, copy.h);
            this.page.blocks.push(copy);
            this.html[copy.id] = this.html[source.id] ?? null;
            this.selectedId = copy.id;
            this.render([copy]);
        },

        reorder(direction) {
            if (this.locked || !this.selected) return;
            const blocks = this.page.blocks;
            const index = blocks.findIndex((b) => b.id === this.selectedId);
            const target = direction === 'front' ? blocks.length - 1 : direction === 'back' ? 0 : index + (direction === 'forward' ? 1 : -1);
            if (target < 0 || target >= blocks.length || target === index) return;
            this.remember();
            const [block] = blocks.splice(index, 1);
            blocks.splice(target, 0, block);
        },

        align(where) {
            const b = this.selected;
            if (this.locked || !b) return;
            const [pw, ph] = this.pageSize;
            this.remember();
            switch (where) {
                case 'left': b.x = MARGIN; break;
                case 'center': b.x = round((pw - b.w) / 2); break;
                case 'right': b.x = round(pw - MARGIN - b.w); break;
                case 'top': b.y = MARGIN; break;
                case 'middle': b.y = round((ph - b.h) / 2); break;
                case 'bottom': b.y = round(ph - MARGIN - b.h); break;
                case 'full': b.x = MARGIN; b.w = pw - 2 * MARGIN; this.render([b]); break;
            }
        },

        setGeometry(key, value) {
            const b = this.selected;
            if (this.locked || !b || value === '' || isNaN(Number(value))) return;
            const [pw, ph] = this.pageSize;
            this.remember();
            const v = round(Number(value));
            if (key === 'w') b.w = Math.max(2, Math.min(pw - b.x, v));
            if (key === 'h') b.h = Math.max(2, Math.min(ph - b.y, v));
            if (key === 'x') b.x = this.clampX(v, b.w);
            if (key === 'y') b.y = this.clampY(v, b.h);
            if (key === 'w' || key === 'h') this.render([b]);
        },

        nudge(dx, dy) {
            const b = this.selected;
            if (this.locked || !b) return;
            this.remember();
            b.x = this.clampX(b.x + dx, b.w);
            b.y = this.clampY(b.y + dy, b.h);
        },

        /* ---------- options (properties panel) ---------- */

        snapshot() {
            return JSON.stringify({ layout: this.layout, pageIndex: this.pageIndex });
        },

        /**
         * Typing into a field is one undo step: the state before the first keystroke is
         * remembered, and the step closes when the field is left (endEdit).
         */
        setOption(key, value) {
            const b = this.selected;
            if (this.locked || !b) return;
            if (!this.pending) {
                this.remember();
                this.pending = true;
            }
            b.options[key] = value;
            this.optionChanged();
        },

        endEdit() {
            this.pending = null;
        },

        optionChanged() {
            if (!this.selected) return;
            this.dirty = true;
            this.render([this.selected], 250);
        },

        toggleCheck(key, value) {
            const b = this.selected;
            if (this.locked || !b) return;
            this.remember();
            const list = Array.isArray(b.options[key]) ? [...b.options[key]] : [];
            const i = list.indexOf(value);
            i === -1 ? list.push(value) : list.splice(i, 1);
            b.options[key] = list;
            this.optionChanged();
        },

        imageUploaded(path) {
            if (!this.selected || this.selected.type !== 'image') return;
            this.remember();
            this.selected.options.path = path;
            this.optionChanged();
        },

        /* ---------- pages ---------- */

        goToPage(index) {
            this.pageIndex = index;
            this.selectedId = null;
            this.renderPage();
        },

        addPage() {
            if (this.locked || this.layout.pages.length >= 6) return;
            this.remember();
            this.layout.pages.push({ blocks: [] });
            this.goToPage(this.layout.pages.length - 1);
        },

        removePage(index) {
            if (this.locked || this.layout.pages.length <= 1) return;
            window.otoConfirm('Delete this page?', 'Its blocks will be removed from the template.', 'Delete page').then((ok) => {
                if (!ok) return;
                this.remember();
                this.layout.pages.splice(index, 1);
                this.goToPage(Math.min(this.pageIndex, this.layout.pages.length - 1));
            });
        },

        moveToPage(target) {
            const b = this.selected;
            if (this.locked || !b || target === this.pageIndex || !this.layout.pages[target]) return;
            this.remember();
            this.page.blocks = this.page.blocks.filter((x) => x.id !== b.id);
            this.layout.pages[target].blocks.push(b);
            this.goToPage(target);
            this.selectedId = b.id;
        },

        toggleOrientation() {
            if (this.locked) return;
            this.remember();
            this.layout.orientation = this.layout.orientation === 'landscape' ? 'portrait' : 'landscape';
            const [pw, ph] = this.pageSize;
            for (const page of this.layout.pages) {
                for (const b of page.blocks) {
                    b.w = Math.min(b.w, pw);
                    b.h = Math.min(b.h, ph);
                    b.x = this.clampX(b.x, b.w);
                    b.y = this.clampY(b.y, b.h);
                }
            }
            this.$nextTick(() => this.fit());
            this.renderPage();
        },

        /* ---------- pointer: move / resize ---------- */

        startMove(event, block) {
            if (this.selectedId !== block.id) this.endEdit();
            this.selectedId = block.id;
            if (this.locked || event.button !== 0) return;
            event.preventDefault();
            this.beginDrag(event, block, 'move');
        },

        startResize(event, block, handle) {
            if (this.locked || event.button !== 0) return;
            event.preventDefault();
            event.stopPropagation();
            this.beginDrag(event, block, handle);
        },

        beginDrag(event, block, mode) {
            this.drag = {
                id: block.id,
                mode,
                startX: event.clientX,
                startY: event.clientY,
                origin: { x: block.x, y: block.y, w: block.w, h: block.h },
                snapshot: JSON.stringify({ layout: this.layout, pageIndex: this.pageIndex }),
                moved: false,
            };
            this.onPointerMove = (e) => this.pointerMove(e);
            this.onPointerUp = () => this.pointerUp();
            window.addEventListener('pointermove', this.onPointerMove);
            window.addEventListener('pointerup', this.onPointerUp);
        },

        pointerMove(event) {
            const d = this.drag;
            const b = this.page.blocks.find((x) => x.id === d?.id);
            if (!d || !b) return;

            const dx = (event.clientX - d.startX) / this.scale;
            const dy = (event.clientY - d.startY) / this.scale;
            if (!d.moved && Math.abs(dx) < 0.5 && Math.abs(dy) < 0.5) return;
            d.moved = true;

            const [pw, ph] = this.pageSize;
            const o = d.origin;

            if (d.mode === 'move') {
                b.x = this.clampX(this.snapValue(o.x + dx), b.w);
                b.y = this.clampY(this.snapValue(o.y + dy), b.h);
                return;
            }

            let { x, y, w, h } = o;
            if (d.mode.includes('e')) w = Math.min(pw - x, this.snapValue(o.w + dx));
            if (d.mode.includes('s')) h = Math.min(ph - y, this.snapValue(o.h + dy));
            if (d.mode.includes('w')) {
                const nx = Math.max(0, Math.min(o.x + o.w - 2, this.snapValue(o.x + dx)));
                w = o.w + (o.x - nx);
                x = nx;
            }
            if (d.mode.includes('n')) {
                const ny = Math.max(0, Math.min(o.y + o.h - 2, this.snapValue(o.y + dy)));
                h = o.h + (o.y - ny);
                y = ny;
            }
            Object.assign(b, { x: round(x), y: round(y), w: round(Math.max(2, w)), h: round(Math.max(2, h)) });
        },

        pointerUp() {
            const d = this.drag;
            this.endDrag();
            if (!d?.moved) return;

            this.history.push(d.snapshot);
            if (this.history.length > HISTORY_LIMIT) this.history.shift();
            this.future = [];
            this.dirty = true;

            // Charts and tables re-flow to the new size.
            const block = this.page.blocks.find((x) => x.id === d.id);
            if (block && d.mode !== 'move') this.render([block]);
        },

        endDrag() {
            window.removeEventListener('pointermove', this.onPointerMove);
            window.removeEventListener('pointerup', this.onPointerUp);
            this.drag = null;
        },

        /* ---------- palette drag & drop ---------- */

        paletteDragStart(event, type) {
            event.dataTransfer.setData('text/plain', type);
            event.dataTransfer.effectAllowed = 'copy';
        },

        drop(event) {
            const type = event.dataTransfer.getData('text/plain');
            if (!this.catalog[type]) return;
            const rect = this.$refs.page.getBoundingClientRect();
            const def = this.catalog[type];
            const x = (event.clientX - rect.left) / this.scale - def.w / 2;
            const y = (event.clientY - rect.top) / this.scale - def.h / 2;
            this.addBlock(type, this.snapValue(x), this.snapValue(y));
        },

        /* ---------- keyboard ---------- */

        keydown(event) {
            const tag = event.target?.tagName;
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || event.target?.isContentEditable) return;
            if (!this.$root.isConnected) return;

            const mod = event.ctrlKey || event.metaKey;
            if (mod && event.key.toLowerCase() === 'z') { event.preventDefault(); event.shiftKey ? this.redo() : this.undo(); return; }
            if (mod && event.key.toLowerCase() === 'y') { event.preventDefault(); this.redo(); return; }
            if (mod && event.key.toLowerCase() === 's') { event.preventDefault(); this.save(); return; }
            if (!this.selected) return;
            if (mod && event.key.toLowerCase() === 'd') { event.preventDefault(); this.duplicate(); return; }

            const step = event.shiftKey ? 5 : 1;
            switch (event.key) {
                case 'Delete':
                case 'Backspace': event.preventDefault(); this.remove(); break;
                case 'ArrowLeft': event.preventDefault(); this.nudge(-step, 0); break;
                case 'ArrowRight': event.preventDefault(); this.nudge(step, 0); break;
                case 'ArrowUp': event.preventDefault(); this.nudge(0, -step); break;
                case 'ArrowDown': event.preventDefault(); this.nudge(0, step); break;
                case 'Escape': this.selectedId = null; break;
            }
        },

        /* ---------- server rendering ---------- */

        renderPage() {
            this.render(this.page.blocks);
            if (this.layout.frame) {
                this.$wire.renderFrame(this.pageIndex, this.layout.pages.length, this.layout.orientation).then((html) => (this.frameHtml = html));
            }
        },

        /** With the header and footer from Lab settings, or without. */
        async toggleFrame(input) {
            const on = input.checked;
            if (on && this.layout.pages.some((p) => p.blocks.length)) {
                const ok = await window.otoConfirm('Use the header and footer from Lab settings?', 'The logo, clinic details, signature and page numbers of this template are removed, because they are part of your header and footer. The other blocks move between the two. You can undo this.', 'Use them');
                if (!ok) {
                    input.checked = false;
                    return;
                }
            }
            const layout = await this.$wire.useFrame(clone(this.layout), on);
            this.remember();
            this.selectedId = null;
            for (const page of layout.pages) {
                for (const block of page.blocks) block.options = { ...this.defaults(block.type), ...block.options };
            }
            this.layout = layout;
            this.pageIndex = Math.min(this.pageIndex, layout.pages.length - 1);
            this.html = {};
            this.renderPage();
        },

        render(blocks, delay = 0) {
            if (!blocks.length) return;
            const key = blocks.map((b) => b.id).join(',');
            clearTimeout(this.renderTimers[key]);
            this.renderTimers[key] = setTimeout(async () => {
                blocks.forEach((b) => (this.loading[b.id] = true));
                try {
                    const html = await this.$wire.renderBlocks(clone(blocks), this.pageIndex, this.layout.pages.length);
                    Object.assign(this.html, html);
                } finally {
                    blocks.forEach((b) => delete this.loading[b.id]);
                }
            }, delay);
        },

        refreshAll() {
            this.html = {};
            this.renderPage();
        },

        /* ---------- save ---------- */

        async save(asCopy = false) {
            if (this.saving || this.phone) return;
            if (this.readOnly && !asCopy) return this.save(true);
            this.saving = true;
            try {
                const result = await this.$wire.save(clone(this.layout), this.name, this.description, asCopy);
                if (result?.key) {
                    this.dirty = false;
                    if (result.navigate) {
                        window.Livewire.navigate(result.url);
                    }
                }
            } finally {
                this.saving = false;
            }
        },
    };
}
