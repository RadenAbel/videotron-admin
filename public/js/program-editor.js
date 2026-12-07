/*
 * Editor program videotron (ala ViPlex) — komponen Alpine.js.
 * Dipakai oleh resources/views/filament/admin/program-editor.blade.php
 *
 * Semua data disimpan lewat Livewire ($wire) dan divalidasi ulang di server.
 */
window.programEditor = function programEditor() {
    const HANDLES = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
    const MIN_SIZE = 16;

    const clamp = (v, min, max) => Math.min(Math.max(v, min), max);
    const uid = () => (window.crypto && crypto.randomUUID)
        ? crypto.randomUUID()
        : 'w-' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
    const copy = (v) => JSON.parse(JSON.stringify(v));

    // Notifikasi Filament (toast di pojok), fallback ke console bila tidak tersedia.
    const notify = (title, body = null, status = 'warning') => {
        if (window.FilamentNotification) {
            const n = new window.FilamentNotification().title(title);
            if (body) n.body(body);
            n[status] ? n[status]() : n.warning();
            n.send();
        } else {
            console.warn(title, body ?? '');
        }
    };

    return {
        loading: true,
        saving: false,
        busy: false,
        handles: HANDLES,

        canvas: { w: 1920, h: 1080 },
        defaultImageDuration: 10,
        maxWidgets: 20,
        maxItems: 100,
        timezone: 'Asia/Jakarta',
        clockFormats: {},
        clockStyles: {},
        defaultText: {},
        defaultClock: {},
        defaultWeather: {},
        defaultRss: {},
        defaultTimer: {},
        defaultColorful: {},
        defaultEnvironment: {},
        defaultTable: {},
        defaultDocument: {},
        defaultCut: {},
        cutDrag: null,
        environmentSensors: {},
        maxRenderBytes: 0,
        pdfjsUrl: null,
        pdfjsWorkerUrl: null,
        renderBusy: '',          // pesan proses render tabel / dokumen
        timerUnits: {},
        rssFeeds: {},             // url → hasil pratinjau feed
        rssLoading: false,
        weather: null,            // data BMKG untuk pratinjau widget cuaca
        weatherLoading: false,
        textMaxLength: 1000,
        now: new Date(),

        pages: [],
        media: {},
        dirty: {},

        currentId: null,
        selectedId: null,
        tab: 'widget',

        zoom: 0.5,
        fitMode: true,
        drag: null,

        // Garis bantu & snap ala Canva.
        snapEnabled: true,
        guides: { v: [], h: [] },

        library: { open: false, type: 'image', items: [], search: '', loading: false, picked: [], mode: 'items' },

        // Modal "perubahan belum disimpan" saat pindah halaman di dalam panel.
        leave: { open: false, url: null, saving: false, reload: false },
        allowLeave: false,

        // ---------------------------------------------------------------
        //  Init & state
        // ---------------------------------------------------------------
        async init() {
            this._onMove = (e) => this.onPointerMove(e);
            this._onUp = () => this.onPointerUp();

            const state = await this.$wire.editorState();
            this.canvas = state.canvas;
            this.defaultImageDuration = state.defaultImageDuration;
            this.maxWidgets = state.maxWidgets;
            this.maxItems = state.maxItems;
            this.timezone = state.timezone || this.timezone;
            this.clockFormats = state.clockFormats || {};
            this.clockStyles = state.clockStyles || {};
            this.defaultText = state.defaultText || {};
            this.defaultClock = state.defaultClock || {};
            this.defaultWeather = state.defaultWeather || {};
            this.defaultRss = state.defaultRss || {};
            this.defaultTimer = state.defaultTimer || {};
            this.timerUnits = state.timerUnits || {};
            this.defaultColorful = state.defaultColorful || {};
            this.defaultEnvironment = state.defaultEnvironment || {};
            this.defaultTable = state.defaultTable || {};
            this.defaultDocument = state.defaultDocument || {};
            this.defaultCut = state.defaultCut || {};
            this.environmentSensors = state.environmentSensors || {};
            this.maxRenderBytes = state.maxRenderBytes || 0;
            this.pdfjsUrl = state.pdfjsUrl;
            this.pdfjsWorkerUrl = state.pdfjsWorkerUrl;
            this.textMaxLength = state.textMaxLength || 1000;
            this._clockTimer = setInterval(() => { this.now = new Date(); }, 1000);
            this.applyState(state);
            this.loading = false;

            if (this.pages.some((p) => (p.widgets || []).some((w) => w.type === 'weather'))) {
                this.loadWeather();
            }
            this.pages.forEach((p) => (p.widgets || []).forEach((w) => { if (w.type === 'rss') this.loadRss(w); }));

            this.$nextTick(() => {
                this.fit();
                if (window.ResizeObserver && this.$refs.viewport) {
                    new ResizeObserver(() => { if (this.fitMode) this.fit(); }).observe(this.$refs.viewport);
                }
            });

            // Tutup tab / refresh / ketik URL: hanya bisa memakai dialog bawaan browser.
            this._onBeforeUnload = (e) => {
                if (this.isDirty && !this.allowLeave) { e.preventDefault(); e.returnValue = ''; }
            };
            window.addEventListener('beforeunload', this._onBeforeUnload);

            // Klik link di dalam panel (sidebar, breadcrumb, tab): pakai modal sendiri.
            this._onLinkClick = (e) => this.interceptLink(e);
            document.addEventListener('click', this._onLinkClick, true);

            // Jika panel memakai SPA mode (wire:navigate).
            this._onNavigate = (e) => {
                if (!this.isDirty || this.allowLeave) return;
                e.preventDefault();
                this.askLeave(e.detail?.url?.toString() ?? null);
            };
            document.addEventListener('livewire:navigate', this._onNavigate);
        },

        destroy() {
            clearInterval(this._clockTimer);
            window.removeEventListener('beforeunload', this._onBeforeUnload);
            document.removeEventListener('click', this._onLinkClick, true);
            document.removeEventListener('livewire:navigate', this._onNavigate);
        },

        // ---------------------------------------------------------------
        //  Keluar halaman saat ada perubahan
        // ---------------------------------------------------------------
        interceptLink(e) {
            if (!this.isDirty || this.allowLeave || e.defaultPrevented) return;
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

            const link = e.target.closest && e.target.closest('a[href]');
            if (!link || link.target === '_blank' || link.hasAttribute('download')) return;

            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;

            const url = new URL(link.href, window.location.href);
            if (url.origin !== window.location.origin) return;
            if (url.pathname === window.location.pathname && url.search === window.location.search) return;

            e.preventDefault();
            e.stopImmediatePropagation();
            this.askLeave(url.toString());
        },

        askLeave(url, reload = false) {
            this.leave = { open: true, url, saving: false, reload };
        },

        go(url) {
            this.allowLeave = true;
            this.leave.open = false;
            if (this.leave.reload) {
                window.location.reload();
            } else if (url) {
                window.location.href = url;
            }
        },

        async saveAndLeave() {
            this.leave.saving = true;
            const ok = await this.save();
            this.leave.saving = false;
            if (ok && !this.isDirty) this.go(this.leave.url);
        },

        discardAndLeave() {
            this.dirty = {};
            this.go(this.leave.url);
        },

        applyState(state, selected = null) {
            this.media = Object.assign({}, this.media, state.media || {});
            this.pages = (state.pages || []).map((p) => Object.assign(p, { widgets: p.widgets || [] }));
            this.dirty = {};

            const wanted = selected ?? this.currentId;
            this.currentId = this.pages.some((p) => p.id === wanted) ? wanted : (this.pages[0]?.id ?? null);

            if (!this.currentPage?.widgets.some((w) => w.id === this.selectedId)) {
                this.selectedId = null;
            }
        },

        get currentPage() { return this.pages.find((p) => p.id === this.currentId) || null; },
        get isLayout() { return this.currentPage?.type === 'layout'; },
        get widgets() { return this.currentPage?.widgets || []; },
        get sortedWidgets() { return [...this.widgets].sort((a, b) => a.z - b.z); },
        get selected() { return this.widgets.find((w) => w.id === this.selectedId) || null; },
        get isDirty() { return Object.keys(this.dirty).length > 0; },
        get zoomLabel() { return Math.round(this.zoom * 100) + '%'; },

        touch(page = this.currentPage) {
            if (page) this.dirty[page.id] = true;
        },

        // ---------------------------------------------------------------
        //  Page list
        // ---------------------------------------------------------------
        selectPage(id) {
            this.currentId = id;
            this.selectedId = null;
            this.tab = this.isLayout ? 'widget' : 'page';
            this.$nextTick(() => { if (this.fitMode) this.fit(); });
        },

        async run(promise, selectAfter = null) {
            this.busy = true;
            try {
                const state = await promise;
                if (state) this.applyState(state, state.selected ?? selectAfter);
            } finally {
                this.busy = false;
            }
        },

        async addPage() {
            if (!(await this.ensureSaved())) return;
            await this.run(this.$wire.createPage());
            this.tab = 'page';
        },

        async duplicatePage() {
            if (!this.currentPage || !(await this.ensureSaved())) return;
            await this.run(this.$wire.duplicatePage(this.currentId));
        },

        async deletePage() {
            const page = this.currentPage;
            if (!page || !(await this.ensureSaved())) return;
            // Konfirmasi lewat modal Filament; setelah dihapus server mengirim event program-refresh.
            this.$wire.mountAction('deletePage', { page: page.id });
        },

        async movePage(direction) {
            if (!this.currentPage || !(await this.ensureSaved())) return;
            await this.run(this.$wire.movePage(this.currentId, direction), this.currentId);
        },

        pageIndex(page) { return this.pages.indexOf(page) + 1; },

        // ---------------------------------------------------------------
        //  Simpan / jadwal / kirim
        // ---------------------------------------------------------------
        payload(page) {
            return {
                id: page.id,
                title: page.title,
                repeat_count: page.repeat_count,
                is_active: page.is_active,
                page_duration: page.type === 'layout' ? (page.page_duration || null) : undefined,
                widgets: page.type === 'layout'
                    ? page.widgets.map((w) => ({
                        id: w.id, type: w.type, x: w.x, y: w.y, w: w.w, h: w.h, z: w.z,
                        items: (w.items || []).map((i) => ({ media_file_id: i.media_file_id, duration: i.duration || null })),
                        text: w.type === 'text' ? w.text : undefined,
                        clock: w.type === 'clock' ? w.clock : undefined,
                        weather: w.type === 'weather' ? w.weather : undefined,
                        rss: w.type === 'rss' ? w.rss : undefined,
                        timer: w.type === 'timer' ? w.timer : undefined,
                        colorful: w.type === 'colorful' ? w.colorful : undefined,
                        environment: w.type === 'environment' ? w.environment : undefined,
                        table: w.type === 'table' ? w.table : undefined,
                        document: w.type === 'document' ? w.document : undefined,
                        cut: w.type === 'cut' ? w.cut : undefined,
                        stream: w.type === 'stream' ? w.stream : undefined,
                        webpage: w.type === 'webpage' ? w.webpage : undefined,
                    }))
                    : undefined,
            };
        },

        async save() {
            if (!this.isDirty || this.saving) return true;
            this.saving = true;
            try {
                // Tabel yang isinya berubah dirender ulang jadi gambar sebelum disimpan.
                for (const page of this.pages.filter((p) => this.dirty[p.id])) {
                    for (const w of (page.widgets || []).filter((x) => x.type === 'table')) {
                        if (!(await this.renderTableIfNeeded(w))) return false;
                    }
                    for (const w of (page.widgets || []).filter((x) => x.type === 'cut' && x.cut?.source_id)) {
                        if (!(await this.renderCutIfNeeded(w))) return false;
                    }
                }

                const changed = this.pages.filter((p) => this.dirty[p.id]).map((p) => this.payload(p));
                const state = await this.$wire.savePages(changed);
                this.applyState(state);
                return true;
            } catch (e) {
                return false;
            } finally {
                this.saving = false;
            }
        },

        async ensureSaved() {
            return this.isDirty ? await this.save() : true;
        },

        async openSchedule() {
            if (!this.currentPage || !(await this.ensureSaved())) return;
            this.$wire.mountAction('pageSchedule', { page: this.currentId });
        },

        async copyProgram() {
            if (!(await this.ensureSaved())) return;
            this.$wire.mountAction('copyProgram');
        },

        async publish() {
            if (!(await this.ensureSaved())) return;
            this.$wire.mountAction('publishContent');
        },

        // ---------------------------------------------------------------
        //  Widget
        // ---------------------------------------------------------------
        isMediaWidget(w) { return !!w && ['image', 'video', 'mixed', 'table', 'document', 'cut'].includes(w.type); },

        addWidget(type) {
            const page = this.currentPage;
            if (!page || !this.isLayout) return;
            if (page.widgets.length >= this.maxWidgets) {
                notify(`Maksimal ${this.maxWidgets} widget per page.`);
                return;
            }

            const { w: cw, h: ch } = this.canvas;
            const first = page.widgets.length === 0;
            let area;

            if (type === 'text' || type === 'rss') {
                // Pita teks di bagian bawah layar.
                const h = Math.max(32, Math.round(ch * 0.15));
                area = { x: 0, y: ch - h, w: cw, h };
            } else if (type === 'colorful') {
                const h = Math.max(32, Math.round(ch * 0.2));
                area = { x: 0, y: Math.round((ch - h) / 2), w: cw, h };
            } else if (type === 'environment' || type === 'table') {
                const w = Math.round(cw * 0.5);
                const h = Math.round(ch * 0.5);
                area = { x: Math.round((cw - w) / 2), y: Math.round((ch - h) / 2), w, h };
            } else if (type === 'timer') {
                // Kotak hitung mundur di tengah atas.
                const w = Math.max(64, Math.round(cw * 0.6));
                const h = Math.max(32, Math.round(ch * 0.18));
                area = { x: Math.round((cw - w) / 2), y: 0, w, h };
            } else if (type === 'weather') {
                // Kotak cuaca di pojok kiri atas.
                const w = Math.max(64, Math.round(cw * 0.3));
                const h = Math.max(32, Math.round(ch * 0.15));
                area = { x: 0, y: 0, w, h };
            } else if (type === 'clock') {
                // Kotak jam di pojok kanan atas.
                const w = Math.max(64, Math.round(cw * 0.25));
                const h = Math.max(32, Math.round(ch * 0.15));
                area = { x: cw - w, y: 0, w, h };
            } else if (first) {
                area = { x: 0, y: 0, w: cw, h: ch };
            } else {
                const w = Math.round(cw / 2);
                const h = Math.round(ch / 2);
                area = { x: Math.round((cw - w) / 2), y: Math.round((ch - h) / 2), w, h };
            }

            const widget = Object.assign({ id: uid(), type, z: this.maxZ() + 1, items: [] }, area);

            if (type === 'text') {
                widget.text = copy(this.defaultText);
                widget.text.font_size = Math.max(8, Math.round(area.h * 0.55));
            }
            if (type === 'clock') {
                widget.clock = copy(this.defaultClock);
                widget.clock.font_size = Math.max(8, Math.round(area.h * 0.45));
            }
            if (type === 'colorful') {
                widget.colorful = copy(this.defaultColorful);
                widget.colorful.font_size = Math.max(8, Math.round(area.h * 0.5));
            }
            if (type === 'environment') widget.environment = copy(this.defaultEnvironment);
            if (type === 'table') {
                widget.table = copy(this.defaultTable);
                widget.table.font_size = Math.max(8, Math.round(area.h / (widget.table.rows.length || 1) * 0.4));
            }
            if (type === 'document') widget.document = copy(this.defaultDocument);
            if (type === 'cut') widget.cut = copy(this.defaultCut);
            if (type === 'stream') widget.stream = { url: '' };
            if (type === 'webpage') widget.webpage = { url: '', refresh_minutes: 0 };
            if (type === 'timer') {
                widget.timer = copy(this.defaultTimer);
                widget.timer.font_size = Math.max(8, Math.round(area.h * 0.45));
                // Default: 7 hari dari sekarang pukul 08:00.
                const d = new Date(this.now.getTime() + 7 * 86400000);
                widget.timer.target = this.wallParts(d).date + 'T08:00';
            }
            if (type === 'rss') {
                widget.rss = copy(this.defaultRss);
                widget.rss.font_size = Math.max(8, Math.round(area.h * 0.5));
            }
            if (type === 'weather') {
                widget.weather = copy(this.defaultWeather);
                widget.weather.font_size = Math.max(8, Math.round(area.h * 0.4));
                this.loadWeather();
            }

            page.widgets.push(widget);
            this.selectedId = widget.id;
            this.tab = 'widget';
            this.touch();

            if (['image', 'video', 'mixed'].includes(widget.type)) this.openLibrary();
            if (widget.type === 'cut') this.openCutSource();
        },

        widgetLabel(w) {
            return {
                image: 'Gambar', video: 'Video', text: 'Teks', clock: 'Jam', weather: 'Cuaca', rss: 'RSS', timer: 'Timer',
                mixed: 'Mixed Media', table: 'Tabel', document: 'Dokumen', colorful: 'Colorful Word',
                environment: 'Environment Monitoring', stream: 'Streaming Media', webpage: 'Web Page', cut: 'Cut-to-Display',
            }[w.type] || w.type;
        },

        /** Jenis file yang boleh masuk ke widget media. */
        itemTypes(w) {
            return { image: ['image'], video: ['video'], mixed: ['image', 'video'], table: ['image'], document: ['image'], cut: ['image'] }[w?.type] || [];
        },

        // ---------------------------------------------------------------
        //  Cut-to-Display: potong bagian gambar lebar agar pas di area layar
        // ---------------------------------------------------------------
        cutSource(w) { return w?.cut?.source_id ? (this.media[w.cut.source_id] || null) : null; },

        async openCutSource() {
            if (this.selected?.type !== 'cut') return;
            this.library.open = true;
            this.library.type = 'image';
            this.library.mode = 'cut';
            this.library.picked = [];
            await this.searchLibrary();
        },

        setCutSource(m) {
            const w = this.selected;
            if (!w || w.type !== 'cut' || m.type !== 'image') return;
            this.media[m.id] = m;
            w.cut.source_id = m.id;
            w.items = [];
            this.cutFitAspect(true);
        },

        /** Kotak potong terbesar dengan rasio sama seperti area widget (di tengah gambar). */
        cutFitAspect(center = false) {
            const w = this.selected;
            const src = this.cutSource(w);
            if (!src || !src.width || !src.height) return;
            const ratio = w.w / w.h;
            let sw = src.width;
            let sh = Math.round(sw / ratio);
            if (sh > src.height) { sh = src.height; sw = Math.round(sh * ratio); }
            const c = w.cut;
            const cx = center ? src.width / 2 : c.sx + c.sw / 2;
            const cy = center ? src.height / 2 : c.sy + c.sh / 2;
            c.sw = sw;
            c.sh = sh;
            c.sx = clamp(Math.round(cx - sw / 2), 0, src.width - sw);
            c.sy = clamp(Math.round(cy - sh / 2), 0, src.height - sh);
            this.touch();
        },

        cutWhole() {
            const w = this.selected;
            const src = this.cutSource(w);
            if (!src) return;
            Object.assign(w.cut, { sx: 0, sy: 0, sw: src.width, sh: src.height });
            this.touch();
        },

        setCut(field, value) {
            const w = this.selected;
            const src = this.cutSource(w);
            if (!src) return;
            const c = w.cut;
            const v = Math.round(Number(value) || 0);
            if (field === 'sx') c.sx = clamp(v, 0, src.width - c.sw);
            if (field === 'sy') c.sy = clamp(v, 0, src.height - c.sh);
            if (field === 'sw') c.sw = clamp(v, 1, src.width - c.sx);
            if (field === 'sh') c.sh = clamp(v, 1, src.height - c.sy);
            this.touch();
        },

        /** Skala pratinjau sumber di panel kanan (lebar tetap ±250px). */
        cutPreviewScale(w) {
            const src = this.cutSource(w);
            return src && src.width ? 250 / src.width : 1;
        },

        cutRectStyle(w) {
            const k = this.cutPreviewScale(w);
            const c = w.cut;
            return `left:${c.sx * k}px;top:${c.sy * k}px;width:${c.sw * k}px;height:${c.sh * k}px`;
        },

        startCutDrag(event, mode) {
            const w = this.selected;
            if (!this.cutSource(w)) return;
            event.preventDefault();
            this.cutDrag = { mode, startX: event.clientX, startY: event.clientY, orig: { ...w.cut } };
            const move = (e) => this.onCutDrag(e);
            const up = () => {
                window.removeEventListener('pointermove', move);
                this.cutDrag = null;
                this.touch();
            };
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up, { once: true });
        },

        onCutDrag(event) {
            const d = this.cutDrag;
            const w = this.selected;
            const src = this.cutSource(w);
            if (!d || !src) return;
            const k = this.cutPreviewScale(w);
            const dx = Math.round((event.clientX - d.startX) / k);
            const dy = Math.round((event.clientY - d.startY) / k);
            const o = d.orig;
            const c = w.cut;

            if (d.mode === 'move') {
                c.sx = clamp(o.sx + dx, 0, src.width - o.sw);
                c.sy = clamp(o.sy + dy, 0, src.height - o.sh);
                return;
            }

            // Ubah ukuran dari pojok kanan bawah. Rasio dikunci saat mode "isi penuh".
            let sw = clamp(o.sw + dx, 8, src.width - o.sx);
            let sh = clamp(o.sh + dy, 8, src.height - o.sy);
            if (c.fit === 'stretch') {
                const ratio = w.w / w.h;
                sh = Math.round(sw / ratio);
                if (o.sy + sh > src.height) { sh = src.height - o.sy; sw = Math.round(sh * ratio); }
            }
            c.sw = sw;
            c.sh = sh;
        },

        /** Pratinjau di kanvas: tampilkan bagian sumber lewat background (tanpa render). */
        cutCanvasStyle(w) {
            const src = this.cutSource(w);
            const c = w.cut;
            if (!src || !c.sw || !c.sh) return '';
            let bw = w.w;
            let bh = w.h;
            let ox = 0;
            let oy = 0;
            if (c.fit === 'contain') {
                const s = Math.min(w.w / c.sw, w.h / c.sh);
                bw = c.sw * s;
                bh = c.sh * s;
                ox = (w.w - bw) / 2;
                oy = (w.h - bh) / 2;
            }
            const z = this.zoom;
            const kx = bw / c.sw;
            const ky = bh / c.sh;
            return [
                `left:${ox * z}px`, `top:${oy * z}px`, `width:${bw * z}px`, `height:${bh * z}px`,
                `background-image:url('${src.url}')`,
                `background-size:${src.width * kx * z}px ${src.height * ky * z}px`,
                `background-position:${-c.sx * kx * z}px ${-c.sy * ky * z}px`,
            ].join(';');
        },

        cutRenderKey(w) {
            const c = w.cut;
            const src = JSON.stringify([c.source_id, c.sx, c.sy, c.sw, c.sh, c.fit, w.w, w.h]);
            let h = 0;
            for (let i = 0; i < src.length; i++) h = (Math.imul(31, h) + src.charCodeAt(i)) | 0;
            return 'c' + (h >>> 0).toString(36) + src.length.toString(36);
        },

        async renderCutIfNeeded(w) {
            const key = this.cutRenderKey(w);
            if (w.cut.render_key === key && w.items.length) return true;

            this.renderBusy = 'Memotong gambar…';
            try {
                const media = await this.$wire.renderCut(w.cut.source_id, {
                    sx: w.cut.sx, sy: w.cut.sy, sw: w.cut.sw, sh: w.cut.sh, fit: w.cut.fit,
                }, w.w, w.h);
                if (!media) return false;
                this.media[media.id] = media;
                w.items = [{ media_file_id: media.id, duration: w.items[0]?.duration ?? null }];
                w.cut.render_key = key;
                return true;
            } finally {
                this.renderBusy = '';
            }
        },

        // ---------------------------------------------------------------
        //  Colorful Word
        // ---------------------------------------------------------------
        addSegment() {
            const c = this.selected?.colorful;
            if (!c || c.segments.length >= 20) return;
            c.segments.push({ text: 'Teks', color: '#ffffff', bold: false, background: null });
            this.touch();
        },

        removeSegment(index) {
            this.selected.colorful.segments.splice(index, 1);
            this.touch();
        },

        setSegment(index, field, value) {
            const seg = this.selected?.colorful?.segments[index];
            if (!seg) return;
            if (field === 'text') value = String(value).slice(0, 300);
            seg[field] = value;
            this.touch();
        },

        colorfulBoxStyle(w, scale) {
            const c = w.colorful || {};
            const justify = { left: 'flex-start', center: 'center', right: 'flex-end' }[c.align] || 'center';
            return `font-size:${(c.font_size || 16) * scale}px;background:${c.background || 'transparent'};justify-content:${justify};text-align:${c.align || 'center'}`;
        },

        segmentStyle(seg) {
            return `color:${seg.color};font-weight:${seg.bold ? 700 : 400};background:${seg.background || 'transparent'}`;
        },

        colorfulScrollStyle(w) {
            const c = w.colorful || {};
            const text = (c.segments || []).map((x) => x.text).join('');
            return this.scrollStyle({ w: w.w, text: { speed: c.speed, font_size: c.font_size, content: text } });
        },

        // ---------------------------------------------------------------
        //  Environment Monitoring (pratinjau memakai contoh nilai)
        // ---------------------------------------------------------------
        sampleSensorValue(key) {
            return {
                temperature: '28', airHumidity: '72', airPressure: '1.01', windSpeed: '12', windDirection: 'Angin Timur',
                rainfall: '0', pmIIV: '35', pmX: '48', pmC: '60', noise: '55', UVR: '310', ambiantLight: '850',
                coII: '410', NOI: '1200', soilTemperature: '27', soilMoisture: '40', soilPH: '6.5', sunshineDuration: '520', snowfall: '0',
            }[key] ?? '-';
        },

        environmentLines(w) {
            const e = w.environment || {};
            return (e.sensors || []).map((key) => {
                const s = this.environmentSensors[key] || { label: key, unit: '' };
                return { key, label: s.label, value: this.sampleSensorValue(key), unit: s.unit };
            });
        },

        toggleSensor(key, on) {
            const e = this.selected?.environment;
            if (!e) return;
            const set = new Set(e.sensors);
            on ? set.add(key) : set.delete(key);
            // Urutan mengikuti daftar sensor.
            e.sensors = Object.keys(this.environmentSensors).filter((k) => set.has(k));
            if (!e.sensors.length) e.sensors = [key];
            this.touch();
        },

        // ---------------------------------------------------------------
        //  Tabel (dirender jadi gambar saat disimpan)
        // ---------------------------------------------------------------
        tableCols(w) { return Math.max(1, ...((w.table?.rows || [[]]).map((r) => r.length))); },

        setCell(r, c, value) {
            const t = this.selected?.table;
            if (!t) return;
            t.rows[r][c] = String(value).slice(0, 100);
            this.touch();
        },

        addRow() {
            const t = this.selected?.table;
            if (!t || t.rows.length >= 30) return;
            t.rows.push(Array(this.tableCols(this.selected)).fill(''));
            this.touch();
        },

        removeRow(r) {
            const t = this.selected?.table;
            if (!t || t.rows.length <= 1) return;
            t.rows.splice(r, 1);
            this.touch();
        },

        addCol() {
            const t = this.selected?.table;
            if (!t || this.tableCols(this.selected) >= 10) return;
            t.rows.forEach((row) => row.push(''));
            this.touch();
        },

        removeCol(c) {
            const t = this.selected?.table;
            if (!t || this.tableCols(this.selected) <= 1) return;
            t.rows.forEach((row) => row.splice(c, 1));
            this.touch();
        },

        tableCellStyle(w, r, scale) {
            const t = w.table;
            const head = t.header && r === 0;
            return [
                `font-size:${t.font_size * scale}px`,
                `color:${head ? t.header_color : t.color}`,
                `background:${head ? t.header_background : t.background}`,
                `border-color:${t.border_color}`,
                `text-align:${t.align}`,
                `font-weight:${head ? 700 : 400}`,
            ].join(';');
        },

        tableRenderKey(w) {
            const t = w.table || {};
            const src = JSON.stringify([t.rows, t.header, t.font_size, t.color, t.background, t.header_color, t.header_background, t.border_color, t.align, w.w, w.h]);
            let h = 0;
            for (let i = 0; i < src.length; i++) h = (Math.imul(31, h) + src.charCodeAt(i)) | 0;
            return 't' + (h >>> 0).toString(36) + src.length.toString(36);
        },

        /** Gambar tabel ke canvas seukuran widget (piksel layar asli). */
        drawTable(w) {
            const t = w.table;
            const canvas = document.createElement('canvas');
            canvas.width = w.w;
            canvas.height = w.h;
            const ctx = canvas.getContext('2d');
            const rows = t.rows.length;
            const cols = this.tableCols(w);
            const cw = w.w / cols;
            const rh = w.h / rows;

            ctx.fillStyle = t.background;
            ctx.fillRect(0, 0, w.w, w.h);
            ctx.textBaseline = 'middle';

            t.rows.forEach((row, r) => {
                const head = t.header && r === 0;
                if (head) {
                    ctx.fillStyle = t.header_background;
                    ctx.fillRect(0, 0, w.w, rh);
                }
                ctx.fillStyle = head ? t.header_color : t.color;
                ctx.font = `${head ? 700 : 400} ${t.font_size}px Arial, Helvetica, sans-serif`;
                ctx.textAlign = t.align;

                for (let c = 0; c < cols; c++) {
                    const pad = Math.max(4, t.font_size * 0.3);
                    const x = t.align === 'left' ? c * cw + pad : t.align === 'right' ? (c + 1) * cw - pad : c * cw + cw / 2;
                    let text = String(row[c] ?? '');
                    // Potong teks yang terlalu panjang dengan "…".
                    while (text.length > 1 && ctx.measureText(text).width > cw - pad * 2) text = text.slice(0, -2) + '…';
                    ctx.save();
                    ctx.beginPath();
                    ctx.rect(c * cw, r * rh, cw, rh);
                    ctx.clip();
                    ctx.fillText(text, x, r * rh + rh / 2);
                    ctx.restore();
                }
            });

            ctx.strokeStyle = t.border_color;
            ctx.lineWidth = Math.max(1, Math.round(Math.min(w.w, w.h) / 400));
            for (let r = 0; r <= rows; r++) { ctx.beginPath(); ctx.moveTo(0, Math.round(r * rh)); ctx.lineTo(w.w, Math.round(r * rh)); ctx.stroke(); }
            for (let c = 0; c <= cols; c++) { ctx.beginPath(); ctx.moveTo(Math.round(c * cw), 0); ctx.lineTo(Math.round(c * cw), w.h); ctx.stroke(); }

            return canvas;
        },

        async renderTableIfNeeded(w) {
            const key = this.tableRenderKey(w);
            if (w.table.render_key === key && w.items.length) return true;

            this.renderBusy = 'Membuat gambar tabel…';
            try {
                const media = await this.uploadCanvas(this.drawTable(w), 'Tabel ' + (this.currentPage?.label || ''));
                if (!media) return false;
                this.media[media.id] = media;
                w.items = [{ media_file_id: media.id, duration: null }];
                w.table.render_key = key;
                return true;
            } finally {
                this.renderBusy = '';
            }
        },

        // ---------------------------------------------------------------
        //  Unggah gambar hasil render (tabel / halaman dokumen)
        // ---------------------------------------------------------------
        canvasToBlob(canvas) {
            return new Promise((resolve) => canvas.toBlob((b) => {
                // PNG terlalu besar → pakai JPEG.
                if (b && this.maxRenderBytes && b.size > this.maxRenderBytes) {
                    canvas.toBlob(resolve, 'image/jpeg', 0.9);
                } else {
                    resolve(b);
                }
            }, 'image/png'));
        },

        async uploadCanvas(canvas, name) {
            const blob = await this.canvasToBlob(canvas);
            if (!blob) { notify('Gagal membuat gambar'); return null; }

            const file = new File([blob], (name || 'render').replace(/[^\w\- ]+/g, '').trim() + (blob.type === 'image/jpeg' ? '.jpg' : '.png'), { type: blob.type });

            const uploaded = await new Promise((resolve) => {
                this.$wire.upload('renderedUpload', file, () => resolve(true), () => resolve(false));
            });

            if (!uploaded) {
                notify('Gambar gagal diunggah', 'Periksa koneksi, atau batas upload_max_filesize / post_max_size di php.ini.');
                return null;
            }

            const media = await this.$wire.storeRendered(name || 'Render');
            if (!media) notify('Gambar gagal disimpan', 'Coba lagi, atau periksa batas ukuran unggahan.');
            return media;
        },

        // ---------------------------------------------------------------
        //  Dokumen PDF → gambar per halaman (pdf.js di browser)
        // ---------------------------------------------------------------
        async importPdf(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            const w = this.selected;
            if (!file || !w || w.type !== 'document') return;

            if (file.type !== 'application/pdf' && !/\.pdf$/i.test(file.name)) {
                notify('Pilih file PDF', 'Word / PowerPoint: simpan dulu sebagai PDF (File › Save As › PDF).');
                return;
            }

            let stage = 'Memuat pembaca PDF';
            try {
                this.renderBusy = 'Membuka dokumen…';
                const pdfjs = await import(this.pdfjsUrl);
                pdfjs.GlobalWorkerOptions.workerSrc = this.pdfjsWorkerUrl;

                stage = 'Membuka file PDF';
                const pdf = await pdfjs.getDocument({ data: await file.arrayBuffer(), isEvalSupported: false }).promise;
                stage = 'Merender halaman';
                const total = Math.min(pdf.numPages, this.maxItems);
                const baseName = file.name.replace(/\.pdf$/i, '');
                const items = [];

                for (let i = 1; i <= total; i++) {
                    this.renderBusy = `Merender halaman ${i} dari ${total}…`;
                    const page = await pdf.getPage(i);
                    const vp1 = page.getViewport({ scale: 1 });
                    // Halaman dimuat utuh di dalam area widget (latar putih, tidak terpotong).
                    const scale = Math.min(w.w / vp1.width, w.h / vp1.height);
                    const vp = page.getViewport({ scale });
                    const canvas = document.createElement('canvas');
                    canvas.width = w.w;
                    canvas.height = w.h;
                    const ctx = canvas.getContext('2d');
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, w.w, w.h);
                    ctx.translate(Math.round((w.w - vp.width) / 2), Math.round((w.h - vp.height) / 2));
                    await page.render({ canvasContext: ctx, viewport: vp }).promise;

                    const media = await this.uploadCanvas(canvas, `${baseName} hal. ${i}`);
                    if (!media) break;
                    this.media[media.id] = media;
                    items.push({ media_file_id: media.id, duration: null });
                }

                if (items.length) {
                    w.items = items;
                    w.document = { name: file.name.slice(0, 150), pages: items.length };
                    this.touch();
                    notify(`${items.length} halaman ditambahkan`, pdf.numPages > total ? `Hanya ${total} halaman pertama yang dipakai.` : null, 'success');
                }
            } catch (e) {
                console.error('[Dokumen]', stage, e);
                const detail = String(e?.message || e || '').slice(0, 200);
                const hint = e?.name === 'PasswordException'
                    ? 'File PDF dikunci kata sandi.'
                    : stage === 'Memuat pembaca PDF'
                        ? `File ${this.pdfjsUrl} tidak bisa dimuat. Pastikan pdf.min.js & pdf.worker.min.js ada di public/vendor/pdfjs/.`
                        : detail;
                notify(`Dokumen gagal diproses (${stage})`, hint);
            } finally {
                this.renderBusy = '';
            }
        },

        // ---------------------------------------------------------------
        //  Streaming Media & Web Page (belum bisa dikirim lewat VNNOX)
        // ---------------------------------------------------------------
        safeHttpUrl(url) {
            try {
                const u = new URL(url);
                return ['http:', 'https:'].includes(u.protocol) ? u.toString() : null;
            } catch (e) {
                return null;
            }
        },

        // ---------------------------------------------------------------
        //  Timer (hitung mundur) — logika sama dengan VideotronContent::timerText()
        // ---------------------------------------------------------------
        /** Tanggal & jam "dinding" di zona waktu videotron. */
        wallParts(date) {
            const p = new Intl.DateTimeFormat('en-CA', { timeZone: this.timezone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' })
                .formatToParts(date).reduce((acc, x) => { acc[x.type] = x.value; return acc; }, {});
            return {
                date: `${p.year}-${p.month}-${p.day}`,
                ms: Date.UTC(+p.year, +p.month - 1, +p.day, +p.hour, +p.minute, +p.second),
            };
        },

        timerText(w) {
            const t = w.timer || {};
            const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(t.target || '');
            if (!m) return 'Timer: isi tanggal tujuan di panel kanan';

            const now = this.wallParts(this.now);
            const targetMs = Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]);
            let value = null;

            if ((t.unit || 'days') === 'days') {
                const [y, mo, d] = now.date.split('-').map(Number);
                const days = Math.round((Date.UTC(+m[1], +m[2] - 1, +m[3]) - Date.UTC(y, mo - 1, d)) / 86400000);
                value = days > 0 ? `${days} hari` : null;
            } else {
                const seconds = Math.floor((targetMs - now.ms) / 1000);
                const days = Math.floor(Math.max(0, seconds) / 86400);
                const hours = Math.floor((Math.max(0, seconds) % 86400) / 3600);
                if (seconds > 0) {
                    value = days && hours ? `${days} hari ${hours} jam` : days ? `${days} hari` : hours ? `${hours} jam` : 'kurang dari 1 jam';
                }
            }

            if (value === null) return t.finished || '(selesai — teks kosong, widget tidak dikirim)';
            return [t.before, value, t.after].filter((x) => x).join(' ');
        },

        timerAsText(w) {
            const t = w.timer || {};
            return Object.assign({}, w, { text: {
                content: this.timerText(w), font_size: t.font_size, color: t.color, background: t.background,
                bold: t.bold, align: t.align, mode: 'static', speed: 1,
            } });
        },

        // ---------------------------------------------------------------
        //  RSS (feed dibaca server, tampil sebagai teks berjalan)
        // ---------------------------------------------------------------
        async loadRss(w, force = false) {
            const url = (w?.rss?.url || '').trim();
            if (!url || this.rssLoading || (this.rssFeeds[url] && !force)) return;
            this.rssLoading = true;
            try {
                this.rssFeeds[url] = await this.$wire.rssPreview(url, w.rss.max_items || 10);
            } catch (e) {
                this.rssFeeds[url] = { ok: false, message: 'Feed tidak bisa dibaca.' };
            } finally {
                this.rssLoading = false;
            }
        },

        rssFeed(w) { return this.rssFeeds[(w?.rss?.url || '').trim()] || null; },

        rssText(w) {
            const feed = this.rssFeed(w);
            if (!w.rss?.url) return 'RSS: isi alamat feed di panel kanan';
            if (!feed) return 'RSS: ' + w.rss.url;
            if (!feed.ok) return '⚠ ' + feed.message;
            const sep = `   ${w.rss.separator || '•'}   `;
            return feed.items.slice(0, w.rss.max_items || 10).map((i) => i.title).join(sep);
        },

        rssAsText(w) {
            // Bentuk widget teks untuk dipakai ulang style & animasi teks berjalan.
            const r = w.rss || {};
            return Object.assign({}, w, { text: {
                content: this.rssText(w), font_size: r.font_size, color: r.color, background: r.background,
                bold: r.bold, align: 'left', mode: 'scroll', speed: r.speed,
            } });
        },

        // ---------------------------------------------------------------
        //  Cuaca (pratinjau dari BMKG)
        // ---------------------------------------------------------------
        async loadWeather(force = false) {
            if ((this.weather && !force) || this.weatherLoading) return;
            this.weatherLoading = true;
            try {
                this.weather = await this.$wire.weatherPreview();
            } catch (e) {
                this.weather = { ok: false, message: 'Data cuaca BMKG belum bisa diambil.' };
            } finally {
                this.weatherLoading = false;
            }
        },

        weatherParts(w) {
            const p = w.weather || {};
            const d = (this.weather && this.weather.ok) ? this.weather : { condition: 'Cerah Berawan', temperature: 30, humidity: 70, wind: 10 };
            const parts = [];
            if (p.show_condition && d.condition) parts.push(d.condition);
            if (p.show_temp && d.temperature !== null && d.temperature !== undefined) parts.push(`${d.temperature}°C`);
            if (p.show_humidity && d.humidity !== null && d.humidity !== undefined) parts.push(`RH ${d.humidity}%`);
            if (p.show_wind && d.wind !== null && d.wind !== undefined) parts.push(`Angin ${d.wind} km/j`);
            return parts;
        },

        weatherText(w) {
            const parts = this.weatherParts(w);
            return w.weather?.one_line ? parts.join(' · ') : parts.join('\n');
        },

        // ---------------------------------------------------------------
        //  Teks & jam
        // ---------------------------------------------------------------
        setProp(group, field, value) {
            const w = this.selected;
            if (!w || !w[group]) return;
            if (field === 'font_size') value = clamp(Math.round(Number(value) || 8), 8, 1000);
            if (field === 'speed') value = clamp(Math.round(Number(value) || 1), 1, 10);
            if (field === 'content') value = String(value).slice(0, this.textMaxLength);
            w[group][field] = value;
            this.touch();
        },

        toggleBackground(group, on) {
            const w = this.selected;
            if (!w || !w[group]) return;
            w[group].background = on ? (w[group].background || '#000000') : null;
            this.touch();
        },

        fitFont(group) {
            const w = this.selected;
            if (!w || !w[group]) return;
            const lines = group === 'text' && w.text.mode === 'static'
                ? Math.max(1, (w.text.content || '').split('\n').length)
                : (group === 'rss' || group === 'timer' ? 1 : group === 'colorful'
                    ? Math.max(1, (w.colorful.segments || []).map((x) => x.text).join('').split('\n').length) : group === 'clock' && w.clock.format === 'full' ? 2
                    : (group === 'weather' && !w.weather.one_line ? Math.max(1, this.weatherParts(w).length) : 1));
            w[group].font_size = clamp(Math.floor((w.h / lines) * 0.8), 8, 1000);
            this.touch();
        },

        textBoxStyle(w, scale) {
            const t = w.text || {};
            const justify = { left: 'flex-start', center: 'center', right: 'flex-end' }[t.align] || 'center';
            return [
                `font-size:${(t.font_size || 16) * scale}px`,
                `color:${t.color || '#fff'}`,
                `background:${t.background || 'transparent'}`,
                `font-weight:${t.bold ? 700 : 400}`,
                `justify-content:${justify}`,
                `text-align:${t.align || 'center'}`,
            ].join(';');
        },

        scrollStyle(w) {
            // Kecepatan 1 (lambat) … 10 (cepat): kira-kira 25…250 px layar per detik.
            const t = w.text || {};
            const pxPerSecond = (t.speed || 3) * 25;
            const distance = w.w + (t.content || '').length * (t.font_size || 16) * 0.6;
            return `animation-duration:${Math.max(2, distance / pxPerSecond)}s`;
        },

        clockBoxStyle(w, scale) {
            const c = w.clock || w.weather || {};
            return [
                `font-size:${(c.font_size || 16) * scale}px`,
                `color:${c.color || '#fff'}`,
                `background:${c.background || 'transparent'}`,
                `font-weight:${c.bold ? 700 : 400}`,
            ].join(';');
        },

        /** Sudut jarum jam analog (derajat) di zona waktu videotron. */
        clockHands() {
            const p = new Intl.DateTimeFormat('en-GB', { timeZone: this.timezone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' })
                .formatToParts(this.now).reduce((acc, x) => { acc[x.type] = Number(x.value); return acc; }, {});
            return {
                h: ((p.hour % 12) + p.minute / 60) * 30,
                m: (p.minute + p.second / 60) * 6,
                s: p.second * 6,
            };
        },

        clockText(w) {
            const format = w.clock?.format || 'time';
            const tz = this.timezone;
            const opt = (o) => new Intl.DateTimeFormat('id-ID', Object.assign({ timeZone: tz }, o)).formatToParts(this.now)
                .reduce((acc, p) => { acc[p.type] = p.value; return acc; }, {});
            const p = opt({ year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23', weekday: 'long' });
            const time = `${p.hour}:${p.minute}:${p.second}`;
            const date = `${p.day}/${p.month}/${p.year}`;

            return {
                time,
                time_short: `${p.hour}:${p.minute}`,
                date,
                date_time: `${date} ${time}`,
                full: `${p.weekday}, ${date}\n${time}`,
            }[format] || time;
        },

        selectWidget(widget) {
            this.selectedId = widget.id;
            this.tab = 'widget';
        },

        deleteWidget() {
            const page = this.currentPage;
            if (!page || !this.selected) return;
            page.widgets = page.widgets.filter((w) => w.id !== this.selectedId);
            this.selectedId = null;
            this.touch();
        },

        maxZ() { return this.widgets.reduce((m, w) => Math.max(m, w.z), 0); },

        reorderZ(mode) {
            const w = this.selected;
            if (!w) return;
            const list = this.sortedWidgets;
            const i = list.indexOf(w);

            if (mode === 'front') { list.splice(i, 1); list.push(w); }
            if (mode === 'back') { list.splice(i, 1); list.unshift(w); }
            if (mode === 'forward' && i < list.length - 1) { [list[i], list[i + 1]] = [list[i + 1], list[i]]; }
            if (mode === 'backward' && i > 0) { [list[i], list[i - 1]] = [list[i - 1], list[i]]; }

            list.forEach((item, index) => { item.z = index + 1; });
            this.touch();
        },

        align(mode) {
            const w = this.selected;
            if (!w) return;
            const { w: cw, h: ch } = this.canvas;
            if (mode === 'left') w.x = 0;
            if (mode === 'center') w.x = Math.round((cw - w.w) / 2);
            if (mode === 'right') w.x = cw - w.w;
            if (mode === 'top') w.y = 0;
            if (mode === 'middle') w.y = Math.round((ch - w.h) / 2);
            if (mode === 'bottom') w.y = ch - w.h;
            if (mode === 'fill') { w.x = 0; w.y = 0; w.w = cw; w.h = ch; }
            this.touch();
        },

        setArea(field, value) {
            const w = this.selected;
            if (!w) return;
            const v = Math.round(Number(value) || 0);
            const { w: cw, h: ch } = this.canvas;

            if (field === 'w') w.w = clamp(v, MIN_SIZE, cw - w.x);
            if (field === 'h') w.h = clamp(v, MIN_SIZE, ch - w.y);
            if (field === 'x') w.x = clamp(v, 0, cw - w.w);
            if (field === 'y') w.y = clamp(v, 0, ch - w.h);
            this.touch();
        },

        widgetStyle(w) {
            const z = this.zoom;
            return `left:${w.x * z}px;top:${w.y * z}px;width:${w.w * z}px;height:${w.h * z}px;z-index:${w.z}`;
        },

        thumbStyle(w, scale) {
            return `left:${w.x * scale}px;top:${w.y * scale}px;width:${w.w * scale}px;height:${w.h * scale}px;z-index:${w.z}`;
        },

        thumbScale() { return 132 / this.canvas.w; },

        firstMedia(w) {
            if (!this.isMediaWidget(w) || w.type === 'table' || w.type === 'cut') return null;
            const item = w.items[0];
            return item ? (this.media[item.media_file_id] || null) : null;
        },

        // ---------------------------------------------------------------
        //  Drag & resize
        // ---------------------------------------------------------------
        startMove(event, widget) {
            if (event.button !== 0) return;
            this.selectWidget(widget);
            this.beginDrag(event, widget, 'move');
        },

        startResize(event, widget, dir) {
            if (event.button !== 0) return;
            this.beginDrag(event, widget, dir);
        },

        beginDrag(event, widget, mode) {
            event.preventDefault();
            this.drag = {
                mode,
                widget,
                startX: event.clientX,
                startY: event.clientY,
                orig: { x: widget.x, y: widget.y, w: widget.w, h: widget.h },
                moved: false,
            };
            window.addEventListener('pointermove', this._onMove);
            window.addEventListener('pointerup', this._onUp, { once: true });
        },

        /**
         * Titik tujuan snap pada satu sumbu: tepi & tengah layar, lalu tepi & tengah widget lain.
         * @returns {{pos: number, kind: string}[]}
         */
        snapTargets(axis, exceptId) {
            const size = axis === 'x' ? this.canvas.w : this.canvas.h;
            const targets = [
                { pos: 0, kind: 'edge' },
                { pos: Math.round(size / 2), kind: 'center' },
                { pos: size, kind: 'edge' },
            ];

            this.widgets.forEach((o) => {
                if (o.id === exceptId) return;
                const start = axis === 'x' ? o.x : o.y;
                const len = axis === 'x' ? o.w : o.h;
                targets.push(
                    { pos: start, kind: 'widget' },
                    { pos: Math.round(start + len / 2), kind: 'widget' },
                    { pos: start + len, kind: 'widget' },
                );
            });

            return targets;
        },

        /**
         * Cari snap terdekat untuk beberapa titik acuan (mis. kiri, tengah, kanan widget).
         * @param {number[]} anchors posisi acuan saat ini
         * @returns {{delta: number, lines: number[]}} geseran yang perlu ditambahkan & garis yang ditampilkan
         */
        findSnap(anchors, targets) {
            const threshold = 6 / this.zoom; // ±6 px di layar, berapa pun zoom-nya
            let best = null;

            anchors.forEach((a) => {
                targets.forEach((t) => {
                    const diff = t.pos - a;
                    if (Math.abs(diff) <= threshold && (best === null || Math.abs(diff) < Math.abs(best))) {
                        best = diff;
                    }
                });
            });

            if (best === null) return { delta: 0, lines: [] };

            // Tampilkan semua garis yang pas setelah digeser (bisa lebih dari satu).
            const lines = [];
            anchors.forEach((a) => {
                targets.forEach((t) => {
                    if (Math.abs(t.pos - (a + best)) < 0.5 && !lines.includes(t.pos)) lines.push(t.pos);
                });
            });

            return { delta: best, lines };
        },

        onPointerMove(event) {
            const d = this.drag;
            if (!d) return;
            const dx = Math.round((event.clientX - d.startX) / this.zoom);
            const dy = Math.round((event.clientY - d.startY) / this.zoom);
            if (dx || dy) d.moved = true;

            const { w: cw, h: ch } = this.canvas;
            const o = d.orig;
            const w = d.widget;
            // Tahan Alt untuk menggeser bebas tanpa snap.
            const snap = this.snapEnabled && !event.altKey;
            const tx = snap ? this.snapTargets('x', w.id) : [];
            const ty = snap ? this.snapTargets('y', w.id) : [];
            const guides = { v: [], h: [] };

            if (d.mode === 'move') {
                let x = clamp(o.x + dx, 0, cw - o.w);
                let y = clamp(o.y + dy, 0, ch - o.h);

                if (snap) {
                    const sx = this.findSnap([x, x + o.w / 2, x + o.w], tx);
                    const sy = this.findSnap([y, y + o.h / 2, y + o.h], ty);
                    x = clamp(Math.round(x + sx.delta), 0, cw - o.w);
                    y = clamp(Math.round(y + sy.delta), 0, ch - o.h);
                    guides.v = sx.lines;
                    guides.h = sy.lines;
                }

                w.x = x;
                w.y = y;
                this.guides = guides;
                return;
            }

            let { x, y, w: width, h: height } = o;
            if (d.mode.includes('e')) {
                let right = clamp(o.x + o.w + dx, o.x + MIN_SIZE, cw);
                if (snap) { const sn = this.findSnap([right], tx); right = clamp(Math.round(right + sn.delta), o.x + MIN_SIZE, cw); guides.v.push(...sn.lines); }
                width = right - o.x;
            }
            if (d.mode.includes('s')) {
                let bottom = clamp(o.y + o.h + dy, o.y + MIN_SIZE, ch);
                if (snap) { const sn = this.findSnap([bottom], ty); bottom = clamp(Math.round(bottom + sn.delta), o.y + MIN_SIZE, ch); guides.h.push(...sn.lines); }
                height = bottom - o.y;
            }
            if (d.mode.includes('w')) {
                x = clamp(o.x + dx, 0, o.x + o.w - MIN_SIZE);
                if (snap) { const sn = this.findSnap([x], tx); x = clamp(Math.round(x + sn.delta), 0, o.x + o.w - MIN_SIZE); guides.v.push(...sn.lines); }
                width = o.w + (o.x - x);
            }
            if (d.mode.includes('n')) {
                y = clamp(o.y + dy, 0, o.y + o.h - MIN_SIZE);
                if (snap) { const sn = this.findSnap([y], ty); y = clamp(Math.round(y + sn.delta), 0, o.y + o.h - MIN_SIZE); guides.h.push(...sn.lines); }
                height = o.h + (o.y - y);
            }
            Object.assign(w, { x, y, w: width, h: height });
            this.guides = guides;
        },

        /** Teks kecil di dekat widget saat digeser / diubah ukurannya. */
        dragInfo() {
            const d = this.drag;
            if (!d || !d.moved) return '';
            const w = d.widget;
            return d.mode === 'move' ? `X ${w.x} · Y ${w.y}` : `${w.w} × ${w.h}`;
        },

        guideStyle(axis, pos) {
            return axis === 'v'
                ? `left:${pos * this.zoom}px;top:0;bottom:0`
                : `top:${pos * this.zoom}px;left:0;right:0`;
        },

        isCenterGuide(axis, pos) {
            return pos === Math.round((axis === 'v' ? this.canvas.w : this.canvas.h) / 2);
        },

        onPointerUp() {
            window.removeEventListener('pointermove', this._onMove);
            this.guides = { v: [], h: [] };
            if (this.drag?.moved) this.touch();
            this.drag = null;
        },

        onKey(event) {
            // F5 / Ctrl+R / Cmd+R: tampilkan modal sendiri, bukan dialog "Reload site?" browser.
            const key = (event.key || '').toLowerCase();
            const isReload = event.key === 'F5' || ((event.ctrlKey || event.metaKey) && key === 'r');
            if (isReload && this.isDirty && !this.allowLeave) {
                event.preventDefault();
                this.askLeave(null, true);
                return;
            }

            const tag = (event.target.tagName || '').toLowerCase();
            const typing = ['input', 'textarea', 'select'].includes(tag) || event.target.isContentEditable;

            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                this.save();
                return;
            }
            if (typing || !this.selected || this.library.open) return;
            if (document.querySelector('.fi-modal-open, .fi-modal.fi-modal-open')) return;

            const step = event.shiftKey ? 10 : 1;
            const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };

            if (moves[event.key]) {
                event.preventDefault();
                const [dx, dy] = moves[event.key];
                this.setArea('x', this.selected.x + dx);
                this.setArea('y', this.selected.y + dy);
            } else if (event.key === 'Delete') {
                event.preventDefault();
                this.deleteWidget();
            }
        },

        // ---------------------------------------------------------------
        //  Zoom
        // ---------------------------------------------------------------
        fit() {
            const vp = this.$refs.viewport;
            if (!vp) return;
            const z = Math.min((vp.clientWidth - 48) / this.canvas.w, (vp.clientHeight - 48) / this.canvas.h);
            this.zoom = clamp(Math.floor(z * 100) / 100, 0.05, 2);
            this.fitMode = true;
        },

        zoomBy(delta) {
            this.zoom = clamp(Math.round((this.zoom + delta) * 100) / 100, 0.05, 2);
            this.fitMode = false;
        },

        zoomActual() { this.zoom = 1; this.fitMode = false; },

        // ---------------------------------------------------------------
        //  Media di widget
        // ---------------------------------------------------------------
        itemDuration(item) {
            if (item.duration) return Number(item.duration);
            const m = this.media[item.media_file_id];
            return (m && m.type === 'video' && m.duration) ? m.duration : this.defaultImageDuration;
        },

        widgetDuration(w) { return (w.items || []).reduce((sum, item) => sum + this.itemDuration(item), 0); },

        pageHasMedia(page) { return (page?.widgets || []).some((w) => this.isMediaWidget(w) && w.items.length); },

        pageDuration(page) {
            if (page.type !== 'layout') return page.duration || 0;
            const longest = page.widgets.reduce((max, w) => Math.max(max, this.widgetDuration(w)), 0);
            if (longest) return longest;
            return page.widgets.length ? (Number(page.page_duration) || this.defaultImageDuration) : 0;
        },

        formatDuration(seconds) {
            seconds = Math.round(seconds || 0);
            if (!seconds) return '–';
            const h = Math.floor(seconds / 3600);
            const m = Math.floor((seconds % 3600) / 60);
            const s = seconds % 60;
            return h ? `${h}j ${m}m ${s}d` : (m ? `${m}m ${s}d` : `${s} detik`);
        },

        moveItem(index, delta) {
            const items = this.selected.items;
            const target = index + delta;
            if (target < 0 || target >= items.length) return;
            [items[index], items[target]] = [items[target], items[index]];
            this.touch();
        },

        removeItem(index) {
            this.selected.items.splice(index, 1);
            this.touch();
        },

        setItemDuration(item, value) {
            const v = Math.round(Number(value) || 0);
            item.duration = v > 0 ? Math.min(v, 86400) : null;
            this.touch();
        },

        addItems(mediaList) {
            const w = this.selected;
            if (!this.isMediaWidget(w)) return;
            let skipped = 0;

            mediaList.forEach((m) => {
                if (!this.itemTypes(w).includes(m.type)) { skipped++; return; }
                if (w.items.length >= this.maxItems) { skipped++; return; }
                this.media[m.id] = m;
                w.items.push({ media_file_id: m.id, duration: null });
            });

            if (skipped) notify(`${skipped} file dilewati`, 'Jenis file tidak cocok dengan widget, atau widget sudah penuh.');
            this.touch();
        },

        // ---------------------------------------------------------------
        //  Media library (picker) & upload
        // ---------------------------------------------------------------
        async openLibrary() {
            if (!['image', 'video', 'mixed'].includes(this.selected?.type)) return;
            this.library.open = true;
            this.library.type = this.selected.type === 'mixed' ? 'all' : this.selected.type;
            this.library.mode = 'items';
            this.library.picked = [];
            await this.searchLibrary();
        },

        async searchLibrary() {
            this.library.loading = true;
            try {
                this.library.items = await this.$wire.mediaLibrary(this.library.type, this.library.search);
            } finally {
                this.library.loading = false;
            }
        },

        togglePick(m) {
            // Mode Cut-to-Display: cukup satu gambar sumber.
            if (this.library.mode === 'cut') {
                this.library.picked = [m];
                return;
            }
            const i = this.library.picked.findIndex((p) => p.id === m.id);
            i >= 0 ? this.library.picked.splice(i, 1) : this.library.picked.push(m);
        },

        isPicked(m) { return this.library.picked.some((p) => p.id === m.id); },

        confirmLibrary() {
            if (this.library.mode === 'cut') {
                if (this.library.picked[0]) this.setCutSource(copy(this.library.picked[0]));
            } else {
                this.addItems(copy(this.library.picked));
            }
            this.library.open = false;
            this.library.mode = 'items';
        },

        uploadMedia() {
            this.library.open = false;
            this.$wire.mountAction('uploadMedia', { widget: this.selectedId });
        },

        onUploaded(detail) {
            const m = detail.media;
            if (!m) return;
            this.media[m.id] = m;
            const target = this.widgets.find((w) => w.id === detail.widget);
            if (target) {
                this.selectedId = target.id;
                target.type === 'cut' ? this.setCutSource(m) : this.addItems([m]);
            }
        },

        statusClass(page) { return 'pe-badge pe-badge-' + (page.status_color || 'gray'); },
    };
};