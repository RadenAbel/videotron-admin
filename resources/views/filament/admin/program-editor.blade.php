{{--
    Editor program ala ViPlex: Page list (kiri) · kanvas (tengah) · properti (kanan).
    Logika ada di public/js/program-editor.js, tampilan di public/css/program-editor.css.
--}}
<x-filament-panels::page>
    @assets
        <link rel="stylesheet" href="{{ asset('css/program-editor.css') }}?v={{ @filemtime(public_path('css/program-editor.css')) ?: '1' }}">
        <script src="{{ asset('js/program-editor.js') }}?v={{ @filemtime(public_path('js/program-editor.js')) ?: '1' }}"></script>
    @endassets

    <div
        class="pe"
        wire:ignore
        x-data="programEditor()"
        x-on:program-refresh.window="applyState($event.detail.state)"
        x-on:program-media-uploaded.window="onUploaded($event.detail)"
        x-on:keydown.window="onKey($event)"
    >
        {{-- ============ Toolbar atas ============ --}}
        <div class="pe-topbar">
            <button type="button" class="pe-tool" x-on:click="save()" :disabled="!isDirty || saving" title="Simpan (Ctrl+S)">
                <x-filament::icon icon="heroicon-o-arrow-down-tray" class="pe-ico" />
                <span x-text="saving ? 'Menyimpan…' : 'Simpan'"></span>
            </button>

            <span class="pe-sep"></span>

            <button type="button" class="pe-tool" x-on:click="addWidget('image')" :disabled="!isLayout" title="Tambah widget gambar">
                <x-filament::icon icon="heroicon-o-photo" class="pe-ico" />
                <span>Gambar</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('video')" :disabled="!isLayout" title="Tambah widget video">
                <x-filament::icon icon="heroicon-o-film" class="pe-ico" />
                <span>Video</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('mixed')" :disabled="!isLayout" title="Gambar & video bergantian dalam satu area">
                <x-filament::icon icon="heroicon-o-squares-2x2" class="pe-ico" />
                <span>Mixed</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('text')" :disabled="!isLayout" title="Tambah teks berjalan / statis">
                <x-filament::icon icon="heroicon-o-language" class="pe-ico" />
                <span>Teks</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('clock')" :disabled="!isLayout" title="Tambah jam digital">
                <x-filament::icon icon="heroicon-o-clock" class="pe-ico" />
                <span>Jam</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('timer')" :disabled="!isLayout" title="Tambah hitung mundur">
                <x-filament::icon icon="heroicon-o-calendar" class="pe-ico" />
                <span>Timer</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('rss')" :disabled="!isLayout" title="Tambah berita RSS (teks berjalan)">
                <x-filament::icon icon="heroicon-o-rss" class="pe-ico" />
                <span>RSS</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('weather')" :disabled="!isLayout" title="Tambah cuaca (lokasi dari kode wilayah BMKG)">
                <x-filament::icon icon="heroicon-o-cloud" class="pe-ico" />
                <span>Cuaca</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('colorful')" :disabled="!isLayout" title="Colorful Word: teks dengan warna berbeda per kata">
                <x-filament::icon icon="heroicon-o-paint-brush" class="pe-ico" />
                <span>Colorful</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('environment')" :disabled="!isLayout" title="Environment Monitoring: data sensor di player">
                <x-filament::icon icon="heroicon-o-beaker" class="pe-ico" />
                <span>Lingkungan</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('table')" :disabled="!isLayout" title="Tabel (dikirim sebagai gambar)">
                <x-filament::icon icon="heroicon-o-table-cells" class="pe-ico" />
                <span>Tabel</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('document')" :disabled="!isLayout" title="Dokumen PDF (tiap halaman jadi gambar)">
                <x-filament::icon icon="heroicon-o-document-text" class="pe-ico" />
                <span>Dokumen</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('cut')" :disabled="!isLayout" title="Cut-to-Display: potong bagian gambar lebar agar pas di layar">
                <x-filament::icon icon="heroicon-o-scissors" class="pe-ico" />
                <span>Cut</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('stream')" :disabled="!isLayout" title="Streaming Media (belum bisa dikirim lewat VNNOX)">
                <x-filament::icon icon="heroicon-o-signal" class="pe-ico" />
                <span>Streaming</span>
            </button>
            <button type="button" class="pe-tool" x-on:click="addWidget('webpage')" :disabled="!isLayout" title="Halaman web (belum bisa dikirim lewat VNNOX)">
                <x-filament::icon icon="heroicon-o-globe-alt" class="pe-ico" />
                <span>Web Page</span>
            </button>

            <span class="pe-busy" x-show="renderBusy" x-cloak x-text="renderBusy"></span>

            <span class="pe-dirty" x-show="isDirty" x-cloak>● Belum disimpan</span>

            <span class="pe-spacer"></span>

            <span class="pe-resolution">
                <span x-text="canvas.w + ' × ' + canvas.h"></span>
            </span>

            <button type="button" class="pe-btn" x-on:click="copyProgram()" :disabled="!pages.length" title="Salin semua page ke videotron lain, lalu kirim">
                <x-filament::icon icon="heroicon-o-square-2-stack" class="pe-ico" />
                <span>Salin ke videotron lain</span>
            </button>
            <button type="button" class="pe-btn pe-btn-primary" x-on:click="publish()" :disabled="!pages.length">
                <x-filament::icon icon="heroicon-o-paper-airplane" class="pe-ico" />
                <span>Kirim</span>
            </button>
        </div>

        <div class="pe-loading" x-show="loading">Memuat editor…</div>

        <div class="pe-body" x-show="!loading" x-cloak>
            {{-- ============ Page list ============ --}}
            <aside class="pe-pages">
                <div class="pe-panel-title">Page List</div>
                <div class="pe-pages-tools">
                    <button type="button" class="pe-icon-btn" x-on:click="addPage()" :disabled="busy" title="Tambah page">
                        <x-filament::icon icon="heroicon-o-plus" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn" x-on:click="duplicatePage()" :disabled="busy || !currentPage" title="Duplikat page">
                        <x-filament::icon icon="heroicon-o-document-duplicate" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn pe-danger" x-on:click="deletePage()" :disabled="busy || !currentPage" title="Hapus page">
                        <x-filament::icon icon="heroicon-o-x-mark" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn" x-on:click="movePage('up')" :disabled="busy || !currentPage || pages[0]?.id === currentId" title="Naikkan">
                        <x-filament::icon icon="heroicon-o-arrow-up" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn" x-on:click="movePage('down')" :disabled="busy || !currentPage || pages[pages.length - 1]?.id === currentId" title="Turunkan">
                        <x-filament::icon icon="heroicon-o-arrow-down" class="pe-ico" />
                    </button>
                </div>

                <div class="pe-pages-list">
                    <template x-for="page in pages" :key="page.id">
                        <button type="button" class="pe-page" :class="{ 'is-current': page.id === currentId, 'is-inactive': !page.is_active }" x-on:click="selectPage(page.id)">
                            <span class="pe-page-no" x-text="pageIndex(page)"></span>
                            <span class="pe-page-body">
                                <span class="pe-thumb" :style="`width:132px;height:${canvas.h * thumbScale()}px`">
                                    <template x-if="page.type === 'layout'">
                                        <span>
                                            <template x-for="w in page.widgets" :key="w.id">
                                                <span class="pe-thumb-widget" :style="thumbStyle(w, thumbScale())">
                                                    <template x-if="firstMedia(w)?.type === 'image'">
                                                        <img :src="firstMedia(w).url" alt="" loading="lazy" draggable="false">
                                                    </template>
                                                    <template x-if="firstMedia(w)?.type === 'video'">
                                                        <span class="pe-thumb-video">▶</span>
                                                    </template>
                                                    <template x-if="w.type === 'text'">
                                                        <span class="pe-text-box" :style="textBoxStyle(w, thumbScale())"><span class="pe-text-line" x-text="w.text.content"></span></span>
                                                    </template>
                                                    <template x-if="['colorful', 'environment', 'stream', 'webpage', 'table'].includes(w.type)">
                                                        <span class="pe-thumb-video" x-text="widgetLabel(w)"></span>
                                                    </template>
                                                    <template x-if="w.type === 'timer'">
                                                        <span class="pe-text-box" :style="textBoxStyle(timerAsText(w), thumbScale())"><span class="pe-text-line" x-text="timerText(w)"></span></span>
                                                    </template>
                                                    <template x-if="w.type === 'rss'">
                                                        <span class="pe-text-box" :style="textBoxStyle(rssAsText(w), thumbScale())"><span class="pe-text-line" x-text="rssText(w)"></span></span>
                                                    </template>
                                                    <template x-if="w.type === 'weather'">
                                                        <span class="pe-text-box" :style="clockBoxStyle(w, thumbScale())"><span class="pe-text-line" x-text="weatherText(w)"></span></span>
                                                    </template>
                                                    <template x-if="w.type === 'clock'">
                                                        <span class="pe-text-box" :style="clockBoxStyle(w, thumbScale())"><span class="pe-text-line" x-text="w.clock.style === 'analog' ? '🕘' : clockText(w)"></span></span>
                                                    </template>
                                                </span>
                                            </template>
                                        </span>
                                    </template>
                                    <template x-if="page.legacy">
                                        <span class="pe-thumb-legacy" x-text="page.legacy.label"></span>
                                    </template>
                                </span>
                                <span class="pe-page-meta">
                                    <span class="pe-page-name" x-text="page.title || page.label"></span>
                                    <span class="pe-page-sub">
                                        <span x-text="page.repeat_count + '×'"></span> ·
                                        <span x-text="formatDuration(pageDuration(page))"></span>
                                    </span>
                                    <span :class="statusClass(page)" x-text="page.status_label"></span>
                                </span>
                            </span>
                        </button>
                    </template>

                    <div class="pe-empty" x-show="!pages.length">
                        Belum ada page. Klik <strong>+</strong> untuk membuat page pertama.
                    </div>
                </div>
            </aside>

            {{-- ============ Kanvas ============ --}}
            <section class="pe-center">
                <div class="pe-canvas-tools">
                    <button type="button" class="pe-icon-btn" x-on:click="zoomBy(-0.1)" title="Perkecil">
                        <x-filament::icon icon="heroicon-o-magnifying-glass-minus" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-zoom" x-on:click="zoomActual()" x-text="zoomLabel" title="100%"></button>
                    <button type="button" class="pe-icon-btn" x-on:click="zoomBy(0.1)" title="Perbesar">
                        <x-filament::icon icon="heroicon-o-magnifying-glass-plus" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn" :class="{ 'is-on': fitMode }" x-on:click="fit()" title="Sesuaikan layar">
                        <x-filament::icon icon="heroicon-o-arrows-pointing-in" class="pe-ico" />
                    </button>

                    <span class="pe-sep"></span>

                    <button type="button" class="pe-icon-btn pe-danger" x-on:click="deleteWidget()" :disabled="!selected" title="Hapus widget (Delete)">
                        <x-filament::icon icon="heroicon-o-trash" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn" x-on:click="align('fill')" :disabled="!selected" title="Layar penuh">
                        <x-filament::icon icon="heroicon-o-arrows-pointing-out" class="pe-ico" />
                    </button>

                    <span class="pe-sep"></span>

                    <button type="button" class="pe-icon-btn" x-on:click="reorderZ('front')" :disabled="!selected" title="Paling depan">
                        <x-filament::icon icon="heroicon-o-chevron-double-up" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn" x-on:click="reorderZ('forward')" :disabled="!selected" title="Maju satu lapis">
                        <x-filament::icon icon="heroicon-o-chevron-up" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn" x-on:click="reorderZ('backward')" :disabled="!selected" title="Mundur satu lapis">
                        <x-filament::icon icon="heroicon-o-chevron-down" class="pe-ico" />
                    </button>
                    <button type="button" class="pe-icon-btn" x-on:click="reorderZ('back')" :disabled="!selected" title="Paling belakang">
                        <x-filament::icon icon="heroicon-o-chevron-double-down" class="pe-ico" />
                    </button>

                    <span class="pe-sep"></span>

                    <button type="button" class="pe-icon-btn pe-txt" x-on:click="align('left')" :disabled="!selected" title="Rata kiri">⇤</button>
                    <button type="button" class="pe-icon-btn pe-txt" x-on:click="align('center')" :disabled="!selected" title="Tengah horizontal">↔</button>
                    <button type="button" class="pe-icon-btn pe-txt" x-on:click="align('right')" :disabled="!selected" title="Rata kanan">⇥</button>
                    <button type="button" class="pe-icon-btn pe-txt" x-on:click="align('top')" :disabled="!selected" title="Rata atas">⤒</button>
                    <button type="button" class="pe-icon-btn pe-txt" x-on:click="align('middle')" :disabled="!selected" title="Tengah vertikal">↕</button>
                    <button type="button" class="pe-icon-btn pe-txt" x-on:click="align('bottom')" :disabled="!selected" title="Rata bawah">⤓</button>

                    <span class="pe-sep"></span>

                    <label class="pe-snap-toggle" title="Garis bantu & tempel otomatis saat menggeser (tahan Alt untuk bebas)">
                        <input type="checkbox" x-model="snapEnabled">
                        <span>Garis bantu</span>
                    </label>
                </div>

                <div class="pe-viewport" x-ref="viewport" x-on:pointerdown.self="selectedId = null">
                    <template x-if="currentPage && isLayout">
                        <div class="pe-stage" :style="`width:${canvas.w * zoom}px;height:${canvas.h * zoom}px`" x-on:pointerdown.self="selectedId = null">
                            <template x-for="w in sortedWidgets" :key="w.id">
                                <div class="pe-widget" :class="{ 'is-selected': w.id === selectedId }" :style="widgetStyle(w)" x-on:pointerdown.stop="startMove($event, w)">
                                    <template x-if="firstMedia(w)?.type === 'image'">
                                        <img :src="firstMedia(w).url" alt="" draggable="false">
                                    </template>
                                    <template x-if="firstMedia(w)?.type === 'video'">
                                        <video :src="firstMedia(w).url + '#t=0.5'" muted playsinline preload="metadata"></video>
                                    </template>
                                    <template x-if="w.type === 'cut' && cutSource(w)">
                                        <div class="pe-cut-canvas"><span :style="cutCanvasStyle(w)"></span></div>
                                    </template>
                                    <template x-if="w.type === 'cut' && !cutSource(w)">
                                        <div class="pe-widget-empty"><span>Cut-to-Display</span><small>Pilih gambar sumber di panel kanan</small></div>
                                    </template>
                                    <template x-if="isMediaWidget(w) && !['table', 'cut'].includes(w.type) && !w.items.length">
                                        <div class="pe-widget-empty">
                                            <span x-text="'Widget ' + widgetLabel(w)"></span>
                                            <small x-text="w.type === 'document' ? 'Pilih file PDF di panel kanan' : 'Tambahkan file di panel kanan'"></small>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'table'">
                                        <div class="pe-table-preview" :style="`grid-template-columns:repeat(${tableCols(w)}, 1fr);grid-template-rows:repeat(${w.table.rows.length}, 1fr);background:${w.table.background}`">
                                            <template x-for="(row, r) in w.table.rows" :key="'r' + r">
                                                <template x-for="(cell, c) in row" :key="'c' + r + '-' + c">
                                                    <span class="pe-table-cell" :style="tableCellStyle(w, r, zoom)" x-text="cell"></span>
                                                </template>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'colorful'">
                                        <div class="pe-text-box" :class="{ 'is-scroll': w.colorful.mode === 'scroll' }" :style="colorfulBoxStyle(w, zoom)">
                                            <span class="pe-text-line" :style="w.colorful.mode === 'scroll' ? colorfulScrollStyle(w) : ''"><template x-for="(seg, i) in w.colorful.segments" :key="i"><span :style="segmentStyle(seg)" x-text="w.colorful.mode === 'scroll' ? seg.text.replace(/\n/g, ' ') : seg.text"></span></template></span>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'environment'">
                                        <div class="pe-env" :style="`color:${w.environment.color};font-weight:${w.environment.bold ? 700 : 400}`">
                                            <template x-for="line in environmentLines(w)" :key="line.key">
                                                <div class="pe-env-row">
                                                    <span :style="`font-size:${w.environment.label_size * zoom}px`" x-text="line.label"></span>
                                                    <span :style="`font-size:${w.environment.value_size * zoom}px`"><span x-text="line.value"></span> <small :style="`font-size:${w.environment.label_size * zoom}px`" x-text="line.unit"></small></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'stream'">
                                        <div class="pe-widget-empty pe-unsupported">
                                            <span>📡 Streaming Media</span>
                                            <small x-text="w.stream.url || 'Isi alamat stream di panel kanan'"></small>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'webpage'">
                                        <div class="pe-webpage">
                                            <template x-if="safeHttpUrl(w.webpage.url)">
                                                <iframe :src="safeHttpUrl(w.webpage.url)" sandbox="allow-scripts" referrerpolicy="no-referrer" loading="lazy" tabindex="-1"
                                                    :style="`width:${100 / zoom}%;height:${100 / zoom}%;transform:scale(${zoom});transform-origin:0 0`"></iframe>
                                            </template>
                                            <template x-if="!safeHttpUrl(w.webpage.url)">
                                                <div class="pe-widget-empty pe-unsupported"><span>🌐 Web Page</span><small>Isi alamat web di panel kanan</small></div>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'text'">
                                        <div class="pe-text-box" :class="{ 'is-scroll': w.text.mode === 'scroll' }" :style="textBoxStyle(w, zoom)">
                                            <span class="pe-text-line" :style="w.text.mode === 'scroll' ? scrollStyle(w) : ''" x-text="w.text.content || ' '"></span>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'clock'">
                                        <div class="pe-text-box" :style="clockBoxStyle(w, zoom)">
                                            <template x-if="w.clock.style === 'analog'">
                                                <svg class="pe-analog" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid meet" aria-hidden="true">
                                            <circle cx="50" cy="50" r="46" fill="none" :stroke="w.clock.color" stroke-width="2.5"/>
                                            @for ($i = 1; $i <= 12; $i++)
                                                <line x1="50" y1="8" x2="50" y2="{{ $i % 3 === 0 ? 16 : 12 }}" stroke-width="{{ $i % 3 === 0 ? 3 : 1.5 }}" transform="rotate({{ $i * 30 }} 50 50)" :stroke="w.clock.color"/>
                                            @endfor
                                            <line x1="50" y1="50" x2="50" y2="27" :stroke="w.clock.color" stroke-width="4" stroke-linecap="round" :transform="`rotate(${clockHands().h} 50 50)`"/>
                                            <line x1="50" y1="50" x2="50" y2="15" :stroke="w.clock.color" stroke-width="2.5" stroke-linecap="round" :transform="`rotate(${clockHands().m} 50 50)`"/>
                                            <line x1="50" y1="56" x2="50" y2="12" stroke="#ef4444" stroke-width="1" stroke-linecap="round" :transform="`rotate(${clockHands().s} 50 50)`"/>
                                            <circle cx="50" cy="50" r="2.5" :fill="w.clock.color"/>
                                        </svg>
                                            </template>
                                            <template x-if="w.clock.style !== 'analog'">
                                                <span class="pe-text-line" x-text="clockText(w)"></span>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'timer'">
                                        <div class="pe-text-box" :style="textBoxStyle(timerAsText(w), zoom)">
                                            <span class="pe-text-line" x-text="timerText(w)"></span>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'rss'">
                                        <div class="pe-text-box is-scroll" :style="textBoxStyle(rssAsText(w), zoom)">
                                            <span class="pe-text-line" :style="scrollStyle(rssAsText(w))" x-text="rssText(w)"></span>
                                        </div>
                                    </template>
                                    <template x-if="w.type === 'weather'">
                                        <div class="pe-text-box" :style="clockBoxStyle(w, zoom)">
                                            <span class="pe-text-line" x-text="weatherText(w)"></span>
                                        </div>
                                    </template>

                                    <template x-if="w.id === selectedId">
                                        <span>
                                            <template x-for="d in handles" :key="d">
                                                <span class="pe-handle" :class="'pe-h-' + d" x-on:pointerdown.stop="startResize($event, w, d)"></span>
                                            </template>
                                        </span>
                                    </template>
                                </div>
                            </template>

                            {{-- Garis bantu (muncul saat menggeser / mengubah ukuran) --}}
                            <template x-for="pos in guides.v" :key="'v' + pos">
                                <span class="pe-guide pe-guide-v" :class="{ 'is-center': isCenterGuide('v', pos) }" :style="guideStyle('v', pos)"></span>
                            </template>
                            <template x-for="pos in guides.h" :key="'h' + pos">
                                <span class="pe-guide pe-guide-h" :class="{ 'is-center': isCenterGuide('h', pos) }" :style="guideStyle('h', pos)"></span>
                            </template>
                            <span class="pe-drag-info" x-show="dragInfo()" x-text="dragInfo()"
                                :style="drag ? `left:${drag.widget.x * zoom}px;top:${(drag.widget.y + drag.widget.h) * zoom + 6}px` : ''"></span>
                        </div>
                    </template>

                    <template x-if="currentPage && currentPage.legacy">
                        <div class="pe-legacy">
                            <strong x-text="currentPage.legacy.label"></strong>
                            <span x-text="currentPage.legacy.detail"></span>
                            <p>Konten ini dibuat dengan versi lama dan tidak bisa diatur di kanvas. Jadwal & status aktif tetap bisa diubah, atau hapus lalu buat page baru.</p>
                        </div>
                    </template>

                    <template x-if="!currentPage">
                        <div class="pe-legacy"><p>Pilih atau buat page di sebelah kiri.</p></div>
                    </template>
                </div>
            </section>

            {{-- ============ Properti ============ --}}
            <aside class="pe-props">
                <div class="pe-tabs">
                    <button type="button" :class="{ 'is-active': tab === 'widget' }" x-on:click="tab = 'widget'">Widget</button>
                    <button type="button" :class="{ 'is-active': tab === 'page' }" x-on:click="tab = 'page'">Page</button>
                </div>

                {{-- Properti widget --}}
                <div class="pe-props-body" x-show="tab === 'widget'">
                    <template x-if="!selected">
                        <p class="pe-hint">Klik widget di kanvas untuk mengatur posisi dan isinya, atau tambah widget lewat tombol <strong>Gambar</strong> / <strong>Video</strong> di atas.</p>
                    </template>

                    <template x-if="selected">
                        <div>
                            <div class="pe-group-title">Area (px)</div>
                            <div class="pe-area">
                                <label>X <input type="number" min="0" :value="selected.x" x-on:change="setArea('x', $event.target.value); $event.target.value = selected.x"></label>
                                <label>Y <input type="number" min="0" :value="selected.y" x-on:change="setArea('y', $event.target.value); $event.target.value = selected.y"></label>
                                <label>W <input type="number" min="16" :value="selected.w" x-on:change="setArea('w', $event.target.value); $event.target.value = selected.w"></label>
                                <label>H <input type="number" min="16" :value="selected.h" x-on:change="setArea('h', $event.target.value); $event.target.value = selected.h"></label>
                            </div>

                            <template x-if="selected.type === 'text'">
                                <div>
                                    <div class="pe-group-title pe-row"><span>Teks</span><span class="pe-muted" x-text="(selected.text.content || '').length + '/' + textMaxLength"></span></div>
                                    <textarea class="pe-textarea" rows="3" :maxlength="textMaxLength" x-model="selected.text.content" x-on:input="touch()" placeholder="Tulis teks yang akan ditampilkan…"></textarea>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Tampilan</span>
                                            <select :value="selected.text.mode" x-on:change="setProp('text', 'mode', $event.target.value)">
                                                <option value="scroll">Berjalan (kanan → kiri)</option>
                                                <option value="static">Diam</option>
                                            </select>
                                        </label>
                                        <label class="pe-field" x-show="selected.text.mode === 'scroll'"><span>Kecepatan (<span x-text="selected.text.speed"></span>)</span>
                                            <input type="range" min="1" max="10" :value="selected.text.speed" x-on:input="setProp('text', 'speed', $event.target.value)">
                                        </label>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Ukuran huruf (px)</span>
                                            <span class="pe-inline">
                                                <input type="number" min="8" max="1000" :value="selected.text.font_size" x-on:change="setProp('text', 'font_size', $event.target.value)">
                                                <button type="button" class="pe-mini" x-on:click="fitFont('text')" title="Sesuaikan dengan tinggi area">Pas</button>
                                            </span>
                                        </label>
                                        <label class="pe-field"><span>Warna teks</span>
                                            <input type="color" :value="selected.text.color" x-on:input="setProp('text', 'color', $event.target.value)">
                                        </label>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Latar</span>
                                            <span class="pe-inline">
                                                <input type="checkbox" :checked="!!selected.text.background" x-on:change="toggleBackground('text', $event.target.checked)">
                                                <input type="color" x-show="selected.text.background" :value="selected.text.background || '#000000'" x-on:input="setProp('text', 'background', $event.target.value)">
                                                <span class="pe-muted" x-show="!selected.text.background">Transparan</span>
                                            </span>
                                        </label>
                                        <label class="pe-field pe-check"><input type="checkbox" :checked="selected.text.bold" x-on:change="setProp('text', 'bold', $event.target.checked)"><span>Tebal</span></label>
                                    </div>

                                    <div class="pe-field"><span>Rata</span>
                                        <span class="pe-seg">
                                            <button type="button" :class="{ 'is-on': selected.text.align === 'left' }" x-on:click="setProp('text', 'align', 'left')">Kiri</button>
                                            <button type="button" :class="{ 'is-on': selected.text.align === 'center' }" x-on:click="setProp('text', 'align', 'center')">Tengah</button>
                                            <button type="button" :class="{ 'is-on': selected.text.align === 'right' }" x-on:click="setProp('text', 'align', 'right')">Kanan</button>
                                        </span>
                                    </div>
                                    <p class="pe-hint">Enter = baris baru (untuk tampilan Diam). Pada mode Berjalan, semua baris digabung jadi satu.</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'clock'">
                                <div>
                                    <label class="pe-field"><span>Jenis jam</span>
                                        <select x-on:change="setProp('clock', 'style', $event.target.value)">
                                            <template x-for="(label, key) in clockStyles" :key="key">
                                                <option :value="key" x-text="label" :selected="key === selected.clock.style"></option>
                                            </template>
                                        </select>
                                    </label>
                                    <p class="pe-warn" x-show="selected.clock.style === 'analog'">Jam analog hanya tampil di editor. Format jam analog belum dipublikasikan di VNNOX OpenAPI, jadi widget ini dilewati saat dikirim. Pakai jam digital agar tampil di videotron.</p>

                                    <label class="pe-field" x-show="selected.clock.style !== 'analog'"><span>Format</span>
                                        <select :value="selected.clock.format" x-on:change="setProp('clock', 'format', $event.target.value)">
                                            <template x-for="(label, key) in clockFormats" :key="key">
                                                <option :value="key" x-text="label" :selected="key === selected.clock.format"></option>
                                            </template>
                                        </select>
                                    </label>

                                    <div class="pe-two-col">
                                        <label class="pe-field" x-show="selected.clock.style !== 'analog'"><span>Ukuran huruf (px)</span>
                                            <span class="pe-inline">
                                                <input type="number" min="8" max="1000" :value="selected.clock.font_size" x-on:change="setProp('clock', 'font_size', $event.target.value)">
                                                <button type="button" class="pe-mini" x-on:click="fitFont('clock')" title="Sesuaikan dengan tinggi area">Pas</button>
                                            </span>
                                        </label>
                                        <label class="pe-field"><span>Warna</span>
                                            <input type="color" :value="selected.clock.color" x-on:input="setProp('clock', 'color', $event.target.value)">
                                        </label>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Latar</span>
                                            <span class="pe-inline">
                                                <input type="checkbox" :checked="!!selected.clock.background" x-on:change="toggleBackground('clock', $event.target.checked)">
                                                <input type="color" x-show="selected.clock.background" :value="selected.clock.background || '#000000'" x-on:input="setProp('clock', 'background', $event.target.value)">
                                                <span class="pe-muted" x-show="!selected.clock.background">Transparan</span>
                                            </span>
                                        </label>
                                        <label class="pe-field pe-check"><input type="checkbox" :checked="selected.clock.bold" x-on:change="setProp('clock', 'bold', $event.target.checked)"><span>Tebal</span></label>
                                    </div>
                                    <p class="pe-hint">Jam mengikuti zona waktu <strong x-text="timezone"></strong> dan berjalan sendiri di videotron.</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'timer'">
                                <div>
                                    <label class="pe-field"><span>Hitung mundur ke</span>
                                        <input type="datetime-local" class="pe-input" :value="selected.timer.target || ''" x-on:change="setProp('timer', 'target', $event.target.value || null)">
                                        <small class="pe-muted">Zona waktu <span x-text="timezone"></span></small>
                                    </label>

                                    <label class="pe-field"><span>Satuan</span>
                                        <select x-on:change="setProp('timer', 'unit', $event.target.value)">
                                            <template x-for="(label, key) in timerUnits" :key="key">
                                                <option :value="key" x-text="label" :selected="key === selected.timer.unit"></option>
                                            </template>
                                        </select>
                                    </label>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Teks sebelum</span>
                                            <input type="text" class="pe-input" maxlength="100" placeholder="Menuju HUT TNI" :value="selected.timer.before" x-on:input="setProp('timer', 'before', $event.target.value)">
                                        </label>
                                        <label class="pe-field"><span>Teks sesudah</span>
                                            <input type="text" class="pe-input" maxlength="100" placeholder="lagi" :value="selected.timer.after" x-on:input="setProp('timer', 'after', $event.target.value)">
                                        </label>
                                    </div>
                                    <label class="pe-field"><span>Teks saat waktunya tiba</span>
                                        <input type="text" class="pe-input" maxlength="150" placeholder="Dirgahayu TNI!" :value="selected.timer.finished" x-on:input="setProp('timer', 'finished', $event.target.value)">
                                    </label>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Ukuran huruf (px)</span>
                                            <span class="pe-inline">
                                                <input type="number" min="8" max="1000" :value="selected.timer.font_size" x-on:change="setProp('timer', 'font_size', $event.target.value)">
                                                <button type="button" class="pe-mini" x-on:click="fitFont('timer')" title="Sesuaikan dengan tinggi area">Pas</button>
                                            </span>
                                        </label>
                                        <label class="pe-field"><span>Warna teks</span>
                                            <input type="color" :value="selected.timer.color" x-on:input="setProp('timer', 'color', $event.target.value)">
                                        </label>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Latar</span>
                                            <span class="pe-inline">
                                                <input type="checkbox" :checked="!!selected.timer.background" x-on:change="toggleBackground('timer', $event.target.checked)">
                                                <input type="color" x-show="selected.timer.background" :value="selected.timer.background || '#000000'" x-on:input="setProp('timer', 'background', $event.target.value)">
                                                <span class="pe-muted" x-show="!selected.timer.background">Transparan</span>
                                            </span>
                                        </label>
                                        <label class="pe-field pe-check"><input type="checkbox" :checked="selected.timer.bold" x-on:change="setProp('timer', 'bold', $event.target.checked)"><span>Tebal</span></label>
                                    </div>

                                    <div class="pe-field"><span>Rata</span>
                                        <span class="pe-seg">
                                            <button type="button" :class="{ 'is-on': selected.timer.align === 'left' }" x-on:click="setProp('timer', 'align', 'left')">Kiri</button>
                                            <button type="button" :class="{ 'is-on': selected.timer.align === 'center' }" x-on:click="setProp('timer', 'align', 'center')">Tengah</button>
                                            <button type="button" :class="{ 'is-on': selected.timer.align === 'right' }" x-on:click="setProp('timer', 'align', 'right')">Kanan</button>
                                        </span>
                                    </div>

                                    <p class="pe-hint">Sisa waktu dihitung server dan dikirim sebagai teks. Videotron diperbarui otomatis saat angkanya berubah (tiap tengah malam, atau tiap jam untuk satuan hari & jam) — setelah pengiriman pertama berhasil.</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'rss'">
                                <div>
                                    <label class="pe-field"><span>Alamat feed RSS / Atom</span>
                                        <span class="pe-inline">
                                            <input type="url" class="pe-input" maxlength="2048" placeholder="https://www.antaranews.com/rss/terkini.xml"
                                                :value="selected.rss.url"
                                                x-on:change="setProp('rss', 'url', $event.target.value.trim()); loadRss(selected)">
                                            <button type="button" class="pe-mini" x-on:click="loadRss(selected, true)" :disabled="rssLoading || !selected.rss.url" title="Ambil ulang feed">↻</button>
                                        </span>
                                    </label>

                                    <div class="pe-feed" x-show="selected.rss.url">
                                        <template x-if="rssLoading"><span class="pe-muted">Membaca feed…</span></template>
                                        <template x-if="!rssLoading && rssFeed(selected) && !rssFeed(selected).ok">
                                            <p class="pe-warn" x-text="rssFeed(selected).message"></p>
                                        </template>
                                        <template x-if="!rssLoading && rssFeed(selected) && rssFeed(selected).ok">
                                            <div>
                                                <strong x-text="rssFeed(selected).title || 'Feed'"></strong>
                                                <ol class="pe-feed-list">
                                                    <template x-for="(item, i) in rssFeed(selected).items.slice(0, selected.rss.max_items)" :key="i">
                                                        <li x-text="item.title"></li>
                                                    </template>
                                                </ol>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Jumlah berita</span>
                                            <input type="number" min="1" max="30" :value="selected.rss.max_items"
                                                x-on:change="setProp('rss', 'max_items', Math.min(30, Math.max(1, parseInt($event.target.value) || 1))); loadRss(selected, true)">
                                        </label>
                                        <label class="pe-field"><span>Pemisah</span>
                                            <input type="text" class="pe-input" maxlength="5" :value="selected.rss.separator" x-on:change="setProp('rss', 'separator', $event.target.value || '•')">
                                        </label>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Ukuran huruf (px)</span>
                                            <span class="pe-inline">
                                                <input type="number" min="8" max="1000" :value="selected.rss.font_size" x-on:change="setProp('rss', 'font_size', $event.target.value)">
                                                <button type="button" class="pe-mini" x-on:click="fitFont('rss')" title="Sesuaikan dengan tinggi area">Pas</button>
                                            </span>
                                        </label>
                                        <label class="pe-field"><span>Kecepatan (<span x-text="selected.rss.speed"></span>)</span>
                                            <input type="range" min="1" max="10" :value="selected.rss.speed" x-on:input="setProp('rss', 'speed', $event.target.value)">
                                        </label>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Warna teks</span>
                                            <input type="color" :value="selected.rss.color" x-on:input="setProp('rss', 'color', $event.target.value)">
                                        </label>
                                        <label class="pe-field"><span>Latar</span>
                                            <span class="pe-inline">
                                                <input type="checkbox" :checked="!!selected.rss.background" x-on:change="toggleBackground('rss', $event.target.checked)">
                                                <input type="color" x-show="selected.rss.background" :value="selected.rss.background || '#000000'" x-on:input="setProp('rss', 'background', $event.target.value)">
                                                <span class="pe-muted" x-show="!selected.rss.background">Transparan</span>
                                            </span>
                                        </label>
                                    </div>
                                    <label class="pe-field pe-check"><input type="checkbox" :checked="selected.rss.bold" x-on:change="setProp('rss', 'bold', $event.target.checked)"><span>Tebal</span></label>

                                    <p class="pe-hint">Feed dibaca oleh server web admin, lalu judul beritanya dikirim ke videotron sebagai teks berjalan. Feed dicek ulang tiap ±15 menit; jika ada berita baru, playlist dikirim ulang otomatis.</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'weather'">
                                <div>
                                    <div class="pe-weather-src">
                                        <template x-if="weatherLoading"><span class="pe-muted">Mengambil data BMKG…</span></template>
                                        <template x-if="!weatherLoading && weather && weather.ok">
                                            <span>
                                                <strong x-text="weather.location"></strong>
                                                <small class="pe-muted">Pratinjau: data BMKG saat ini</small>
                                            </span>
                                        </template>
                                        <template x-if="!weatherLoading && weather && !weather.ok">
                                            <span class="pe-warn" x-text="weather.message"></span>
                                        </template>
                                        <button type="button" class="pe-mini" x-on:click="loadWeather(true)" :disabled="weatherLoading" title="Ambil ulang data BMKG">↻</button>
                                    </div>
                                    <p class="pe-warn" x-show="weather && weather.ok && !weather.has_coordinates">Koordinat lokasi tidak tersedia dari BMKG, jadi widget cuaca belum bisa dikirim ke videotron.</p>

                                    <div class="pe-group-title">Tampilkan</div>
                                    <div class="pe-checks">
                                        <label><input type="checkbox" :checked="selected.weather.show_condition" x-on:change="setProp('weather', 'show_condition', $event.target.checked)"> Kondisi</label>
                                        <label><input type="checkbox" :checked="selected.weather.show_temp" x-on:change="setProp('weather', 'show_temp', $event.target.checked)"> Suhu</label>
                                        <label><input type="checkbox" :checked="selected.weather.show_humidity" x-on:change="setProp('weather', 'show_humidity', $event.target.checked)"> Kelembapan</label>
                                        <label><input type="checkbox" :checked="selected.weather.show_wind" x-on:change="setProp('weather', 'show_wind', $event.target.checked)"> Angin</label>
                                        <label><input type="checkbox" :checked="selected.weather.one_line" x-on:change="setProp('weather', 'one_line', $event.target.checked)"> Satu baris</label>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Ukuran huruf (px)</span>
                                            <span class="pe-inline">
                                                <input type="number" min="8" max="1000" :value="selected.weather.font_size" x-on:change="setProp('weather', 'font_size', $event.target.value)">
                                                <button type="button" class="pe-mini" x-on:click="fitFont('weather')" title="Sesuaikan dengan tinggi area">Pas</button>
                                            </span>
                                        </label>
                                        <label class="pe-field"><span>Warna</span>
                                            <input type="color" :value="selected.weather.color" x-on:input="setProp('weather', 'color', $event.target.value)">
                                        </label>
                                    </div>

                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Latar</span>
                                            <span class="pe-inline">
                                                <input type="checkbox" :checked="!!selected.weather.background" x-on:change="toggleBackground('weather', $event.target.checked)">
                                                <input type="color" x-show="selected.weather.background" :value="selected.weather.background || '#000000'" x-on:input="setProp('weather', 'background', $event.target.value)">
                                                <span class="pe-muted" x-show="!selected.weather.background">Transparan</span>
                                            </span>
                                        </label>
                                        <label class="pe-field pe-check"><input type="checkbox" :checked="selected.weather.bold" x-on:change="setProp('weather', 'bold', $event.target.checked)"><span>Tebal</span></label>
                                    </div>
                                    <p class="pe-hint">Lokasi & koordinat diambil dari kode wilayah BMKG videotron. Di videotron, angka cuaca diperbarui otomatis oleh VNNOX sehingga bisa sedikit berbeda dengan BMKG.</p>
                                    <p class="pe-hint">Sumber pratinjau: BMKG (Badan Meteorologi, Klimatologi, dan Geofisika).</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'colorful'">
                                <div>
                                    <div class="pe-group-title pe-row"><span>Potongan teks</span><span class="pe-muted" x-text="selected.colorful.segments.length + '/20'"></span></div>
                                    <ol class="pe-segments">
                                        <template x-for="(seg, i) in selected.colorful.segments" :key="i">
                                            <li class="pe-segment">
                                                <textarea rows="1" class="pe-input" maxlength="300" :value="seg.text" x-on:input="setSegment(i, 'text', $event.target.value)"></textarea>
                                                <span class="pe-inline">
                                                    <input type="color" :value="seg.color" x-on:input="setSegment(i, 'color', $event.target.value)" title="Warna teks">
                                                    <label class="pe-mini-check" title="Tebal"><input type="checkbox" :checked="seg.bold" x-on:change="setSegment(i, 'bold', $event.target.checked)"> B</label>
                                                    <label class="pe-mini-check" title="Latar"><input type="checkbox" :checked="!!seg.background" x-on:change="setSegment(i, 'background', $event.target.checked ? (seg.background || '#000000') : null)"> Latar</label>
                                                    <input type="color" x-show="seg.background" :value="seg.background || '#000000'" x-on:input="setSegment(i, 'background', $event.target.value)" title="Warna latar">
                                                    <button type="button" class="pe-mini pe-danger" x-on:click="removeSegment(i)" title="Hapus">✕</button>
                                                </span>
                                            </li>
                                        </template>
                                    </ol>
                                    <button type="button" class="pe-btn pe-block" x-on:click="addSegment()" :disabled="selected.colorful.segments.length >= 20">+ Tambah potongan teks</button>

                                    <div class="pe-two-col" style="margin-top:.75rem">
                                        <label class="pe-field"><span>Tampilan</span>
                                            <select x-on:change="setProp('colorful', 'mode', $event.target.value)">
                                                <option value="static" :selected="selected.colorful.mode === 'static'">Diam</option>
                                                <option value="scroll" :selected="selected.colorful.mode === 'scroll'">Berjalan</option>
                                            </select>
                                        </label>
                                        <label class="pe-field" x-show="selected.colorful.mode === 'scroll'"><span>Kecepatan (<span x-text="selected.colorful.speed"></span>)</span>
                                            <input type="range" min="1" max="10" :value="selected.colorful.speed" x-on:input="setProp('colorful', 'speed', $event.target.value)">
                                        </label>
                                    </div>
                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Ukuran huruf (px)</span>
                                            <span class="pe-inline">
                                                <input type="number" min="8" max="1000" :value="selected.colorful.font_size" x-on:change="setProp('colorful', 'font_size', $event.target.value)">
                                                <button type="button" class="pe-mini" x-on:click="fitFont('colorful')">Pas</button>
                                            </span>
                                        </label>
                                        <label class="pe-field"><span>Latar area</span>
                                            <span class="pe-inline">
                                                <input type="checkbox" :checked="!!selected.colorful.background" x-on:change="toggleBackground('colorful', $event.target.checked)">
                                                <input type="color" x-show="selected.colorful.background" :value="selected.colorful.background || '#000000'" x-on:input="setProp('colorful', 'background', $event.target.value)">
                                            </span>
                                        </label>
                                    </div>
                                    <div class="pe-field"><span>Rata</span>
                                        <span class="pe-seg">
                                            <button type="button" :class="{ 'is-on': selected.colorful.align === 'left' }" x-on:click="setProp('colorful', 'align', 'left')">Kiri</button>
                                            <button type="button" :class="{ 'is-on': selected.colorful.align === 'center' }" x-on:click="setProp('colorful', 'align', 'center')">Tengah</button>
                                            <button type="button" :class="{ 'is-on': selected.colorful.align === 'right' }" x-on:click="setProp('colorful', 'align', 'right')">Kanan</button>
                                        </span>
                                    </div>
                                    <p class="pe-hint">Tiap potongan punya warna, tebal, dan latar sendiri. Enter di dalam potongan = baris baru (mode Diam).</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'environment'">
                                <div>
                                    <p class="pe-warn">Data diambil dari <strong>sensor lingkungan yang terpasang di player/controller</strong> videotron. Tanpa sensor, angka tidak akan muncul di layar. Nilai di kanvas hanyalah contoh.</p>
                                    <div class="pe-group-title">Sensor yang ditampilkan</div>
                                    <div class="pe-checks">
                                        <template x-for="(sensor, key) in environmentSensors" :key="key">
                                            <label><input type="checkbox" :checked="selected.environment.sensors.includes(key)" x-on:change="toggleSensor(key, $event.target.checked)"> <span x-text="sensor.label"></span></label>
                                        </template>
                                    </div>
                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Ukuran label (px)</span>
                                            <input type="number" min="8" max="1000" :value="selected.environment.label_size" x-on:change="setProp('environment', 'label_size', Math.max(8, Math.min(1000, parseInt($event.target.value) || 8)))">
                                        </label>
                                        <label class="pe-field"><span>Ukuran nilai (px)</span>
                                            <input type="number" min="8" max="1000" :value="selected.environment.value_size" x-on:change="setProp('environment', 'value_size', Math.max(8, Math.min(1000, parseInt($event.target.value) || 8)))">
                                        </label>
                                    </div>
                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Warna</span>
                                            <input type="color" :value="selected.environment.color" x-on:input="setProp('environment', 'color', $event.target.value)">
                                        </label>
                                        <label class="pe-field"><span>Perbarui tiap (menit)</span>
                                            <input type="number" min="1" max="1440" :value="selected.environment.refresh_minutes" x-on:change="setProp('environment', 'refresh_minutes', Math.max(1, Math.min(1440, parseInt($event.target.value) || 10)))">
                                        </label>
                                    </div>
                                    <div class="pe-checks">
                                        <label><input type="checkbox" :checked="selected.environment.bold" x-on:change="setProp('environment', 'bold', $event.target.checked)"> Tebal</label>
                                        <label><input type="checkbox" :checked="selected.environment.scroll" x-on:change="setProp('environment', 'scroll', $event.target.checked)"> Berjalan</label>
                                    </div>
                                </div>
                            </template>

                            <template x-if="selected.type === 'table'">
                                <div>
                                    <div class="pe-group-title pe-row"><span>Isi tabel</span><span class="pe-muted" x-text="selected.table.rows.length + ' × ' + tableCols(selected)"></span></div>
                                    <div class="pe-table-edit">
                                        <table>
                                            <thead><tr>
                                                <template x-for="(_, c) in selected.table.rows[0]" :key="'h' + c">
                                                    <th><button type="button" class="pe-mini pe-danger" x-on:click="removeCol(c)" :disabled="tableCols(selected) <= 1" title="Hapus kolom">✕</button></th>
                                                </template>
                                                <th></th>
                                            </tr></thead>
                                            <tbody>
                                                <template x-for="(row, r) in selected.table.rows" :key="'row' + r">
                                                    <tr>
                                                        <template x-for="(cell, c) in row" :key="'cell' + r + '-' + c">
                                                            <td><input type="text" class="pe-input" maxlength="100" :value="cell" x-on:input="setCell(r, c, $event.target.value)"></td>
                                                        </template>
                                                        <td><button type="button" class="pe-mini pe-danger" x-on:click="removeRow(r)" :disabled="selected.table.rows.length <= 1" title="Hapus baris">✕</button></td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div class="pe-add-media">
                                        <button type="button" class="pe-btn" x-on:click="addRow()" :disabled="selected.table.rows.length >= 30">+ Baris</button>
                                        <button type="button" class="pe-btn" x-on:click="addCol()" :disabled="tableCols(selected) >= 10">+ Kolom</button>
                                    </div>
                                    <label class="pe-field pe-check"><input type="checkbox" :checked="selected.table.header" x-on:change="setProp('table', 'header', $event.target.checked)"><span>Baris pertama = judul kolom</span></label>
                                    <div class="pe-two-col">
                                        <label class="pe-field"><span>Ukuran huruf (px)</span>
                                            <input type="number" min="8" max="500" :value="selected.table.font_size" x-on:change="setProp('table', 'font_size', Math.min(500, $event.target.value))">
                                        </label>
                                        <div class="pe-field"><span>Rata</span>
                                            <span class="pe-seg">
                                                <button type="button" :class="{ 'is-on': selected.table.align === 'left' }" x-on:click="setProp('table', 'align', 'left')">Kiri</button>
                                                <button type="button" :class="{ 'is-on': selected.table.align === 'center' }" x-on:click="setProp('table', 'align', 'center')">Tengah</button>
                                                <button type="button" :class="{ 'is-on': selected.table.align === 'right' }" x-on:click="setProp('table', 'align', 'right')">Kanan</button>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="pe-color-grid">
                                        <label>Teks <input type="color" :value="selected.table.color" x-on:input="setProp('table', 'color', $event.target.value)"></label>
                                        <label>Latar <input type="color" :value="selected.table.background" x-on:input="setProp('table', 'background', $event.target.value)"></label>
                                        <label>Teks judul <input type="color" :value="selected.table.header_color" x-on:input="setProp('table', 'header_color', $event.target.value)"></label>
                                        <label>Latar judul <input type="color" :value="selected.table.header_background" x-on:input="setProp('table', 'header_background', $event.target.value)"></label>
                                        <label>Garis <input type="color" :value="selected.table.border_color" x-on:input="setProp('table', 'border_color', $event.target.value)"></label>
                                    </div>
                                    <p class="pe-hint">Saat disimpan, tabel otomatis dibuat menjadi gambar seukuran area widget lalu dikirim ke videotron sebagai gambar.</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'cut'">
                                <div>
                                    <button type="button" class="pe-btn pe-block" x-on:click="openCutSource()">
                                        <x-filament::icon icon="heroicon-o-photo" class="pe-ico" />
                                        <span x-text="cutSource(selected) ? 'Ganti gambar sumber' : 'Pilih gambar sumber'"></span>
                                    </button>

                                    <template x-if="cutSource(selected)">
                                        <div>
                                            <p class="pe-muted" style="margin:.4rem 0">
                                                <span x-text="cutSource(selected).name"></span> ·
                                                <span x-text="cutSource(selected).width + '×' + cutSource(selected).height"></span>
                                            </p>
                                            <div class="pe-cut-source" :style="`width:250px;height:${cutSource(selected).height * cutPreviewScale(selected)}px;background-image:url('${cutSource(selected).url}')`">
                                                <div class="pe-cut-rect" :style="cutRectStyle(selected)" x-on:pointerdown="startCutDrag($event, 'move')">
                                                    <span class="pe-cut-handle" x-on:pointerdown.stop="startCutDrag($event, 'resize')"></span>
                                                </div>
                                            </div>
                                            <p class="pe-hint">Geser kotak untuk memilih bagian yang tampil; tarik pojok kanan bawah untuk mengubah ukurannya.</p>

                                            <div class="pe-area">
                                                <label>X <input type="number" min="0" :value="selected.cut.sx" x-on:change="setCut('sx', $event.target.value)"></label>
                                                <label>Y <input type="number" min="0" :value="selected.cut.sy" x-on:change="setCut('sy', $event.target.value)"></label>
                                                <label>W <input type="number" min="1" :value="selected.cut.sw" x-on:change="setCut('sw', $event.target.value)"></label>
                                                <label>H <input type="number" min="1" :value="selected.cut.sh" x-on:change="setCut('sh', $event.target.value)"></label>
                                            </div>

                                            <div class="pe-add-media" style="margin-top:.6rem">
                                                <button type="button" class="pe-btn" x-on:click="cutFitAspect()" title="Samakan rasio kotak potong dengan area widget">Pas rasio</button>
                                                <button type="button" class="pe-btn" x-on:click="cutWhole()">Seluruh gambar</button>
                                            </div>

                                            <div class="pe-field"><span>Penyesuaian</span>
                                                <span class="pe-seg">
                                                    <button type="button" :class="{ 'is-on': selected.cut.fit === 'stretch' }" x-on:click="setProp('cut', 'fit', 'stretch'); cutFitAspect()">Isi penuh</button>
                                                    <button type="button" :class="{ 'is-on': selected.cut.fit === 'contain' }" x-on:click="setProp('cut', 'fit', 'contain')">Utuh + bingkai</button>
                                                </span>
                                            </div>
                                        </div>
                                    </template>
                                    <p class="pe-hint">Saat disimpan, server memotong bagian yang dipilih sesuai ukuran area widget lalu dikirim sebagai gambar. Untuk videotron berjajar: pakai gambar sumber yang sama di tiap videotron, lalu pilih bagian masing-masing.</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'document'">
                                <div>
                                    <label class="pe-btn pe-block pe-file">
                                        <x-filament::icon icon="heroicon-o-document-arrow-up" class="pe-ico" />
                                        <span x-text="selected.items.length ? 'Ganti file PDF' : 'Pilih file PDF'"></span>
                                        <input type="file" accept="application/pdf,.pdf" x-on:change="importPdf($event)" :disabled="!!renderBusy">
                                    </label>
                                    <p class="pe-muted" x-show="selected.document.name" style="margin:.4rem 0 0">
                                        <span x-text="selected.document.name"></span> · <span x-text="selected.document.pages"></span> halaman
                                    </p>
                                    <p class="pe-hint">Tiap halaman PDF dibuat menjadi gambar seukuran area widget (di browser), lalu diputar bergantian. Untuk Word / PowerPoint / Excel, simpan dulu sebagai PDF. Atur ukuran widget sebelum memilih file.</p>
                                </div>
                            </template>

                            <template x-if="selected.type === 'stream'">
                                <div>
                                    <p class="pe-warn">Streaming Media belum didukung VNNOX OpenAPI, jadi widget ini <strong>dilewati saat dikirim</strong>. Untuk siaran langsung, atur lewat ViPlex/VNNOX untuk sementara.</p>
                                    <label class="pe-field"><span>Alamat stream (HLS / RTMP / RTSP)</span>
                                        <input type="url" class="pe-input" maxlength="2048" placeholder="https://contoh.com/live/index.m3u8" :value="selected.stream.url" x-on:change="setProp('stream', 'url', $event.target.value.trim())">
                                    </label>
                                </div>
                            </template>

                            <template x-if="selected.type === 'webpage'">
                                <div>
                                    <p class="pe-warn">Web Page belum didukung VNNOX OpenAPI, jadi widget ini <strong>dilewati saat dikirim</strong>. Banyak situs juga menolak ditampilkan di dalam halaman lain, sehingga pratinjaunya bisa kosong.</p>
                                    <label class="pe-field"><span>Alamat web</span>
                                        <input type="url" class="pe-input" maxlength="2048" placeholder="https://contoh.go.id" :value="selected.webpage.url" x-on:change="setProp('webpage', 'url', $event.target.value.trim())">
                                    </label>
                                    <label class="pe-field"><span>Muat ulang tiap (menit, 0 = tidak)</span>
                                        <input type="number" min="0" max="1440" :value="selected.webpage.refresh_minutes" x-on:change="setProp('webpage', 'refresh_minutes', Math.max(0, Math.min(1440, parseInt($event.target.value) || 0)))">
                                    </label>
                                </div>
                            </template>

                            <template x-if="isMediaWidget(selected)">
                            <div>
                            <div class="pe-group-title pe-row">
                                <span x-text="{ video: 'Daftar video', mixed: 'Daftar media', table: 'Gambar tabel', document: 'Halaman dokumen', cut: 'Hasil potongan' }[selected.type] || 'Daftar gambar'"></span>
                                <span class="pe-muted">Total: <span x-text="formatDuration(widgetDuration(selected))"></span></span>
                            </div>

                            <div class="pe-add-media" x-show="['image', 'video', 'mixed'].includes(selected.type)">
                                <button type="button" class="pe-btn" x-on:click="openLibrary()">
                                    <x-filament::icon icon="heroicon-o-folder-open" class="pe-ico" /> Pilih dari Media
                                </button>
                                <button type="button" class="pe-btn" x-on:click="uploadMedia()">
                                    <x-filament::icon icon="heroicon-o-arrow-up-tray" class="pe-ico" /> Unggah
                                </button>
                            </div>

                            <ol class="pe-items">
                                <template x-for="(item, index) in selected.items" :key="index + '-' + item.media_file_id">
                                    <li class="pe-item">
                                        <span class="pe-item-thumb">
                                            <template x-if="media[item.media_file_id]?.type === 'image'">
                                                <img :src="media[item.media_file_id].url" alt="" loading="lazy">
                                            </template>
                                            <template x-if="media[item.media_file_id]?.type === 'video'">
                                                <span>▶</span>
                                            </template>
                                        </span>
                                        <span class="pe-item-main">
                                            <span class="pe-item-name" x-text="media[item.media_file_id]?.name || 'Media #' + item.media_file_id"></span>
                                            <label class="pe-item-dur">
                                                <input type="number" min="1" max="86400"
                                                    :value="item.duration || ''"
                                                    :placeholder="itemDuration({ media_file_id: item.media_file_id })"
                                                    x-on:change="setItemDuration(item, $event.target.value)">
                                                <span>detik</span>
                                            </label>
                                        </span>
                                        <span class="pe-item-actions">
                                            <button type="button" x-on:click="moveItem(index, -1)" :disabled="index === 0" title="Naikkan">↑</button>
                                            <button type="button" x-on:click="moveItem(index, 1)" :disabled="index === selected.items.length - 1" title="Turunkan">↓</button>
                                            <button type="button" class="pe-danger" x-on:click="removeItem(index)" title="Hapus">✕</button>
                                        </span>
                                    </li>
                                </template>
                            </ol>

                            <p class="pe-hint" x-show="selected.items.length > 1">File diputar bergantian di area widget ini sesuai urutan. Durasi kosong = otomatis (gambar <span x-text="defaultImageDuration"></span> detik, video sepanjang videonya).</p>
                            </div>
                            </template>
                        </div>
                    </template>
                </div>

                {{-- Properti page --}}
                <div class="pe-props-body" x-show="tab === 'page'">
                    <template x-if="currentPage">
                        <div>
                            <label class="pe-field">
                                <span>Nama page</span>
                                <input type="text" maxlength="150" x-model="currentPage.title" :placeholder="currentPage.label" x-on:input="touch()">
                            </label>

                            <div class="pe-two">
                                <label class="pe-field">
                                    <span>Diputar (kali)</span>
                                    <input type="number" min="1" max="999" x-model.number="currentPage.repeat_count" x-on:input="touch()">
                                </label>
                                <label class="pe-field pe-check">
                                    <input type="checkbox" x-model="currentPage.is_active" x-on:change="touch()">
                                    <span>Aktif</span>
                                </label>
                            </div>

                            <label class="pe-field" x-show="isLayout && !pageHasMedia(currentPage)">
                                <span>Durasi page (detik)</span>
                                <input type="number" min="1" max="65535" x-model.number="currentPage.page_duration" :placeholder="defaultImageDuration" x-on:input="touch()">
                                <small class="pe-muted">Dipakai jika page hanya berisi teks/jam. Jika ada gambar/video, durasi mengikuti medianya.</small>
                            </label>

                            <dl class="pe-info">
                                <dt>Durasi 1 putaran</dt>
                                <dd x-text="formatDuration(pageDuration(currentPage))"></dd>
                                <dt>Status</dt>
                                <dd><span :class="statusClass(currentPage)" x-text="currentPage.status_label"></span></dd>
                                <dt>Masa berlaku</dt>
                                <dd x-text="currentPage.validity || 'Tanpa batas'"></dd>
                                <dt>Jam tayang</dt>
                                <dd>
                                    <template x-for="line in currentPage.schedule" :key="line"><div x-text="line"></div></template>
                                    <span x-show="!currentPage.schedule.length">Setiap saat</span>
                                </dd>
                            </dl>

                            <button type="button" class="pe-btn pe-block" x-on:click="openSchedule()">
                                <x-filament::icon icon="heroicon-o-calendar-days" class="pe-ico" /> Atur jadwal & Apply Schedule
                            </button>
                        </div>
                    </template>
                </div>
            </aside>
        </div>

        {{-- ============ Konfirmasi: perubahan belum disimpan ============ --}}
        <div class="pe-modal" x-show="leave.open" x-cloak x-on:keydown.escape.window="leave.open = false">
            <div class="pe-modal-backdrop" x-on:click="leave.open = false"></div>
            <div class="pe-modal-box pe-confirm" role="alertdialog" aria-modal="true" aria-labelledby="pe-leave-title">
                <div class="pe-confirm-icon">
                    <x-filament::icon icon="heroicon-o-exclamation-triangle" class="pe-ico" />
                </div>
                <h2 id="pe-leave-title" class="pe-confirm-title" x-text="leave.reload ? 'Muat ulang halaman?' : 'Perubahan belum disimpan'"></h2>
                <p class="pe-confirm-text" x-text="leave.reload
                    ? 'Ada perubahan di editor yang belum disimpan. Simpan dulu sebelum memuat ulang?'
                    : 'Ada perubahan di editor yang belum disimpan. Simpan dulu sebelum pindah halaman?'"></p>
                <div class="pe-confirm-actions">
                    <button type="button" class="pe-btn pe-btn-primary" x-on:click="saveAndLeave()" :disabled="leave.saving">
                        <span x-text="leave.saving ? 'Menyimpan…' : (leave.reload ? 'Simpan lalu muat ulang' : 'Simpan lalu pindah')"></span>
                    </button>
                    <button type="button" class="pe-btn pe-danger" x-on:click="discardAndLeave()" :disabled="leave.saving" x-text="leave.reload ? 'Muat ulang tanpa menyimpan' : 'Buang perubahan'"></button>
                    <button type="button" class="pe-btn" x-on:click="leave.open = false" :disabled="leave.saving">Batal</button>
                </div>
            </div>
        </div>

        {{-- ============ Media library picker ============ --}}
        <div class="pe-modal" x-show="library.open" x-cloak x-on:keydown.escape.window="library.open = false">
            <div class="pe-modal-backdrop" x-on:click="library.open = false"></div>
            <div class="pe-modal-box" role="dialog" aria-modal="true">
                <div class="pe-modal-head">
                    <strong x-text="library.mode === 'cut' ? 'Pilih gambar sumber (Cut-to-Display)' : ({ video: 'Pilih video', all: 'Pilih gambar / video' }[library.type] || 'Pilih gambar')"></strong>
                    <input type="search" placeholder="Cari nama media…" x-model="library.search" x-on:input.debounce.400ms="searchLibrary()">
                    <button type="button" class="pe-icon-btn" x-on:click="library.open = false" title="Tutup">✕</button>
                </div>

                <div class="pe-library">
                    <template x-for="m in library.items" :key="m.id">
                        <button type="button" class="pe-lib-item" :class="{ 'is-picked': isPicked(m) }" x-on:click="togglePick(m)">
                            <span class="pe-lib-thumb">
                                <template x-if="m.type === 'image'"><img :src="m.url" alt="" loading="lazy"></template>
                                <template x-if="m.type === 'video'"><video :src="m.url + '#t=0.5'" muted preload="metadata"></video></template>
                            </span>
                            <span class="pe-lib-name" x-text="m.name"></span>
                            <span class="pe-lib-meta" x-text="m.size + (m.duration ? ' · ' + m.duration + ' dtk' : '') + (m.width ? ' · ' + m.width + '×' + m.height : '')"></span>
                        </button>
                    </template>
                    <p class="pe-hint" x-show="!library.loading && !library.items.length">Belum ada media. Klik <strong>Unggah baru</strong>.</p>
                    <p class="pe-hint" x-show="library.loading">Memuat…</p>
                </div>

                <div class="pe-modal-foot">
                    <button type="button" class="pe-btn" x-on:click="uploadMedia()">
                        <x-filament::icon icon="heroicon-o-arrow-up-tray" class="pe-ico" /> Unggah baru
                    </button>
                    <span class="pe-spacer"></span>
                    <button type="button" class="pe-btn" x-on:click="library.open = false">Batal</button>
                    <button type="button" class="pe-btn pe-btn-primary" x-on:click="confirmLibrary()" :disabled="!library.picked.length">
                        Tambahkan (<span x-text="library.picked.length"></span>)
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>