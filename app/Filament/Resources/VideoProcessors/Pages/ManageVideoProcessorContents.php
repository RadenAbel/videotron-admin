<?php

namespace App\Filament\Resources\VideoProcessors\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\MediaFiles\Schemas\MediaFileForm;
use App\Filament\Resources\VideoProcessors\Actions\PublishContentAction;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use App\Jobs\PublishVideotronContent;
use App\Models\MediaFile;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Media\ImageCropper;
use App\Services\Rss\RssFeedService;
use App\Services\Weather\BmkgWeatherService;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Editor program ala ViPlex untuk satu videotron:
 * daftar Page (kiri) · kanvas widget (tengah) · properti widget/page (kanan).
 *
 * Tampilan & interaksi (drag, resize, zoom) ditangani Alpine.js di
 * public/js/program-editor.js; semua penyimpanan divalidasi ulang di sini.
 */
class ManageVideoProcessorContents extends Page
{
    use HasAdminBreadcrumbs;
    use InteractsWithRecord;
    use WithFileUploads;

    protected static string $resource = VideoProcessorResource::class;

    protected string $view = 'filament.admin.program-editor';

    protected static ?string $navigationLabel = 'Konten';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(auth()->user()?->can('manageContent', $this->record), 403);
    }

    /** Tab "Konten" hanya untuk admin & operator. */
    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->canManageContent();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Konten · '.$this->getRecord()->name;
    }

    /** Dashboard > Video Processor > {nama} > Konten */
    public function getBreadcrumbs(): array
    {
        $resource = static::getResource();

        return $this->withDashboardBreadcrumb([
            $resource::getUrl('index') => 'Video Processor',
            $resource::getUrl('view', ['record' => $this->getRecord()]) => $this->getRecord()->name,
            'Konten',
        ]);
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function processor(): VideoProcessor
    {
        /** @var VideoProcessor */
        return $this->getRecord();
    }

    // ------------------------------------------------------------------
    //  Data untuk editor
    // ------------------------------------------------------------------

    /** State awal editor (dipanggil sekali dari view). */
    public function editorState(): array
    {
        $processor = $this->processor();
        $pages = $processor->contents()->get();
        $media = $this->mediaFor($pages);

        return [
            'canvas' => ['w' => $processor->canvasWidth(), 'h' => $processor->canvasHeight()],
            'defaultImageDuration' => (int) config('videotron.media.default_image_duration', 10),
            'maxWidgets' => VideotronContent::MAX_WIDGETS,
            'maxItems' => VideotronContent::MAX_WIDGET_ITEMS,
            'timezone' => VideotronContent::timezone(),
            'clockFormats' => VideotronContent::CLOCK_FORMATS,
            'clockStyles' => VideotronContent::CLOCK_STYLES,
            'defaultText' => VideotronContent::DEFAULT_TEXT,
            'defaultClock' => VideotronContent::DEFAULT_CLOCK,
            'defaultWeather' => VideotronContent::DEFAULT_WEATHER,
            'defaultRss' => VideotronContent::DEFAULT_RSS,
            'defaultTimer' => VideotronContent::DEFAULT_TIMER,
            'defaultColorful' => VideotronContent::DEFAULT_COLORFUL,
            'defaultEnvironment' => VideotronContent::DEFAULT_ENVIRONMENT,
            'defaultTable' => VideotronContent::DEFAULT_TABLE,
            'defaultDocument' => VideotronContent::DEFAULT_DOCUMENT,
            'defaultCut' => VideotronContent::DEFAULT_CUT,
            'environmentSensors' => collect(VideotronContent::ENVIRONMENT_SENSORS)->map(fn (array $s): array => ['label' => $s[0], 'unit' => $s[1]])->all(),
            'maxRenderBytes' => (int) config('videotron.media.max_size_kb') * 1024,
            // Alamat relatif (tanpa host APP_URL): module & worker wajib satu origin dengan halaman,
            // jadi tetap jalan walau editor dibuka lewat 127.0.0.1 sementara APP_URL berisi IP LAN.
            'pdfjsUrl' => (string) parse_url(asset('vendor/pdfjs/pdf.min.js'), PHP_URL_PATH),
            'pdfjsWorkerUrl' => (string) parse_url(asset('vendor/pdfjs/pdf.worker.min.js'), PHP_URL_PATH),
            'timerUnits' => VideotronContent::TIMER_UNITS,
            'textMaxLength' => VideotronContent::TEXT_MAX_LENGTH,
            'pages' => $pages->map(fn (VideotronContent $page): array => $this->pagePayload($page, $media))->values()->all(),
            'media' => $media->map(fn (MediaFile $file): array => $this->mediaPayload($file))->all(),
            'editUrl' => VideoProcessorResource::getUrl('edit', ['record' => $processor]),
        ];
    }

    /** @return Collection<int, MediaFile> media per id untuk semua widget */
    protected function mediaFor(Collection $pages): Collection
    {
        $ids = $pages->flatMap(fn (VideotronContent $page): array => $page->widgetMediaIds())->unique()->values();

        return MediaFile::query()->whereKey($ids)->get()->keyBy('id');
    }

    protected function pagePayload(VideotronContent $page, Collection $media): array
    {
        $processor = $this->processor();
        $isLayout = $page->type === VideotronContent::TYPE_LAYOUT;
        $status = $page->playbackStatus();

        return [
            'id' => $page->id,
            'type' => $page->type,
            'title' => (string) $page->title,
            'label' => $page->displayTitle(),
            'sort_order' => $page->sort_order,
            'is_active' => (bool) $page->is_active,
            'repeat_count' => $page->repeat_count ?: 1,
            'page_duration' => $isLayout ? $page->duration_seconds : null,
            'widgets' => $isLayout ? $page->resolvedWidgets($processor->canvasWidth(), $processor->canvasHeight()) : [],
            'duration' => $isLayout ? $page->layoutDuration($media) : $page->effectiveDuration(),
            'status' => $status,
            'status_label' => VideotronContent::PLAYBACK_LABELS[$status] ?? $status,
            'status_color' => VideotronContent::PLAYBACK_COLORS[$status] ?? 'gray',
            'validity' => $page->validitySummary(),
            'schedule' => $page->scheduleLines(),
            // Konten versi lama (live stream / cuaca) tidak bisa diedit di kanvas.
            'legacy' => $isLayout ? null : [
                'label' => VideotronContent::TYPE_LABELS[$page->type] ?? $page->type,
                'detail' => $page->type === VideotronContent::TYPE_STREAM ? Str::limit((string) $page->stream_url, 80) : null,
            ],
        ];
    }

    protected function mediaPayload(MediaFile $file): array
    {
        return [
            'id' => $file->id,
            'name' => $file->name,
            'type' => $file->type,
            'url' => $file->previewUrl(),
            'duration' => $file->isVideo() && $file->duration_ms ? (int) ceil($file->duration_ms / 1000) : null,
            'width' => $file->width,
            'height' => $file->height,
            'size' => Number::fileSize((int) $file->size),
        ];
    }

    /** State page terbaru setelah ada perubahan di server. */
    protected function freshPages(): array
    {
        $state = $this->editorState();

        return ['pages' => $state['pages'], 'media' => $state['media']];
    }

    protected function findPage(mixed $id): ?VideotronContent
    {
        return $this->processor()->contents()->whereKey((int) $id)->first();
    }

    protected function authorizePage(VideotronContent $page): void
    {
        abort_unless(auth()->user()?->can('update', $page), 403);
    }

    // ------------------------------------------------------------------
    //  Aksi yang dipanggil dari editor ($wire.xxx)
    // ------------------------------------------------------------------

    /**
     * Simpan perubahan beberapa page sekaligus.
     *
     * @param  list<array{id: int, title?: ?string, repeat_count?: int, is_active?: bool, page_duration?: ?int, widgets?: array}>  $pages
     */
    public function savePages(array $pages): array
    {
        abort_unless(auth()->user()?->can('manageContent', $this->processor()), 403);

        $processor = $this->processor();
        [$cw, $ch] = [$processor->canvasWidth(), $processor->canvasHeight()];
        $pages = array_slice(array_values(array_filter($pages, 'is_array')), 0, 200);

        // Media yang dipakai: cek ada & tipenya cocok dengan widget.
        $mediaIds = collect($pages)
            ->flatMap(fn (array $page): array => collect($page['widgets'] ?? [])->flatMap(fn ($w): array => array_column((array) ($w['items'] ?? []), 'media_file_id'))->all())
            ->map(fn ($id): int => (int) $id)
            ->unique();
        $media = MediaFile::query()->whereKey($mediaIds)->pluck('type', 'id');
        $dropped = 0;

        DB::transaction(function () use ($pages, $media, $cw, $ch, &$dropped): void {
            foreach ($pages as $data) {
                $page = $this->findPage($data['id'] ?? 0);

                if (! $page) {
                    continue;
                }

                $this->authorizePage($page);

                $page->title = filled($data['title'] ?? null) ? mb_substr(trim((string) $data['title']), 0, 150) : null;
                $page->repeat_count = (int) ($data['repeat_count'] ?? 1);
                $page->is_active = (bool) ($data['is_active'] ?? true);

                if ($page->type === VideotronContent::TYPE_LAYOUT && array_key_exists('page_duration', $data)) {
                    $duration = (int) ($data['page_duration'] ?? 0);
                    $page->duration_seconds = $duration > 0 ? min($duration, 65_535) : null;
                }

                if ($page->type === VideotronContent::TYPE_LAYOUT && array_key_exists('widgets', $data)) {
                    $widgets = VideotronContent::normalizeWidgets($data['widgets']);

                    foreach ($widgets as &$widget) {
                        if (! in_array($widget['type'], VideotronContent::MEDIA_WIDGETS, true)) {
                            $widget['items'] = [];
                        }

                        $before = count($widget['items']);
                        $allowed = VideotronContent::widgetItemTypes($widget['type']);
                        $widget['items'] = array_values(array_filter(
                            $widget['items'],
                            fn (array $item): bool => in_array($media[$item['media_file_id']] ?? null, $allowed, true),
                        ));
                        $dropped += $before - count($widget['items']);

                        // Jepit ke dalam layar.
                        $widget['w'] = max(16, min($widget['w'] ?: $cw, $cw));
                        $widget['h'] = max(16, min($widget['h'] ?: $ch, $ch));
                        $widget['x'] = min($widget['x'], $cw - $widget['w']);
                        $widget['y'] = min($widget['y'], $ch - $widget['h']);
                    }
                    unset($widget);

                    $page->widgets = $widgets;
                }

                $page->save();
            }
        });

        Notification::make()
            ->success()
            ->title('Perubahan disimpan')
            ->body($dropped > 0 ? "{$dropped} file dilepas karena sudah dihapus atau jenisnya tidak cocok dengan widget." : null)
            ->send();

        return $this->freshPages();
    }

    public function createPage(): array
    {
        abort_unless(auth()->user()?->can('create', VideotronContent::class), 403);

        $page = $this->processor()->contents()->create([
            'type' => VideotronContent::TYPE_LAYOUT,
            'widgets' => [],
        ]);

        return $this->freshPages() + ['selected' => $page->id];
    }

    public function duplicatePage(int $id): array
    {
        $source = $this->findPage($id);
        abort_unless($source && auth()->user()?->can('create', VideotronContent::class), 403);

        $copy = DB::transaction(function () use ($source): VideotronContent {
            $this->processor()->contents()->where('sort_order', '>', $source->sort_order)->increment('sort_order');

            $copy = $source->replicate(['created_by']);
            $copy->sort_order = $source->sort_order + 1;
            $copy->title = filled($source->title) ? mb_substr($source->title.' (salinan)', 0, 150) : null;
            $copy->widgets = array_map(fn (array $w): array => ['id' => (string) Str::uuid()] + $w, $source->widgets ?? []);
            $copy->save();

            return $copy;
        });

        return $this->freshPages() + ['selected' => $copy->id];
    }

    public function movePage(int $id, string $direction): array
    {
        abort_unless(auth()->user()?->can('reorder', VideotronContent::class), 403);

        DB::transaction(function () use ($id, $direction): void {
            // Rapikan urutan jadi 1..n dulu, lalu tukar dengan tetangganya.
            $ids = $this->processor()->contents()->pluck('id')->values()->all();
            $index = array_search($id, $ids, true);
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || ! isset($ids[$target])) {
                return;
            }

            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

            foreach ($ids as $order => $pageId) {
                VideotronContent::query()->whereKey($pageId)->update(['sort_order' => $order + 1]);
            }
        });

        return $this->freshPages();
    }

    /**
     * Data cuaca BMKG untuk pratinjau widget Cuaca di editor (dipanggil saat dibutuhkan saja).
     */
    public function weatherPreview(): array
    {
        $processor = $this->processor();

        if (blank($processor->bmkg_adm4)) {
            return ['ok' => false, 'message' => 'Kode wilayah BMKG videotron ini belum diisi. Isi di tab Ubah agar cuaca bisa tampil dan dikirim.'];
        }

        $forecast = app(BmkgWeatherService::class)->forecastFor($processor);

        if (! $forecast) {
            return ['ok' => false, 'message' => 'Data cuaca BMKG belum bisa diambil. Pratinjau memakai contoh data.'];
        }

        $now = $forecast->current();

        return [
            'ok' => true,
            'location' => $forecast->location,
            'has_coordinates' => $forecast->latitude !== null && $forecast->longitude !== null,
            'condition' => $now['description'],
            'temperature' => $now['temperature'] !== null ? (int) round($now['temperature']) : null,
            'humidity' => $now['humidity'] !== null ? (int) round($now['humidity']) : null,
            'wind' => $now['wind_speed'] !== null ? (int) round($now['wind_speed']) : null,
            'icon' => $now['icon'],
        ];
    }

    /** Pratinjau judul berita dari feed RSS (dibaca server, dengan pengaman SSRF). */
    public function rssPreview(string $url, int $limit = 10): array
    {
        abort_unless(auth()->user()?->can('manageContent', $this->processor()), 403);

        return app(RssFeedService::class)->fetch(mb_substr(trim($url), 0, 2048), $limit);
    }

    /** File gambar hasil render di browser (tabel / halaman dokumen), diunggah lewat Livewire. */
    public $renderedUpload = null;

    /**
     * Simpan gambar hasil render (tabel / halaman PDF) ke Media library.
     * File dicek ulang di server: harus PNG/JPEG asli dan tidak melebihi batas ukuran.
     */
    public function storeRendered(string $name): ?array
    {
        abort_unless(auth()->user()?->can('create', MediaFile::class), 403);

        $file = $this->renderedUpload;
        $this->renderedUpload = null;

        if (! $file instanceof TemporaryUploadedFile) {
            return null;
        }

        $mime = (string) $file->getMimeType();
        $maxBytes = (int) config('videotron.media.max_size_kb') * 1024;

        if (! in_array($mime, ['image/png', 'image/jpeg'], true) || $file->getSize() > $maxBytes || ! @getimagesize($file->getRealPath())) {
            $file->delete();
            Notification::make()->danger()->title('Gambar hasil render ditolak')->send();

            return null;
        }

        $disk = (string) config('videotron.media.disk');
        $path = $file->storeAs(
            (string) config('videotron.media.directory'),
            Str::uuid().($mime === 'image/png' ? '.png' : '.jpg'),
            ['disk' => $disk, 'visibility' => 'private'],
        );

        $media = MediaFile::create([
            'path' => $path,
            'name' => mb_substr(trim(preg_replace('/[^\P{C}]/u', '', $name) ?? '') ?: 'Render', 0, 150),
            'original_name' => mb_substr($name, 0, 200).($mime === 'image/png' ? '.png' : '.jpg'),
        ]);

        return $this->mediaPayload($media);
    }

    /**
     * Cut-to-Display: potong gambar sumber di server sesuai area widget, simpan sebagai media baru.
     *
     * @param  array{sx?: int, sy?: int, sw?: int, sh?: int, fit?: string}  $cut
     */
    public function renderCut(int $sourceId, array $cut, int $width, int $height): ?array
    {
        abort_unless(auth()->user()?->can('manageContent', $this->processor()), 403);
        abort_unless(auth()->user()?->can('create', MediaFile::class), 403);

        $source = MediaFile::query()->whereKey($sourceId)->where('type', MediaFile::TYPE_IMAGE)->first();

        if (! $source) {
            Notification::make()->danger()->title('Gambar sumber tidak ditemukan')->send();

            return null;
        }

        $cut = VideotronContent::normalizeCutProps(['source_id' => $sourceId] + $cut);

        try {
            $media = app(ImageCropper::class)->cut(
                $source,
                $cut,
                min($width, $this->processor()->canvasWidth()),
                min($height, $this->processor()->canvasHeight()),
                'Potongan '.$source->name,
            );
        } catch (\RuntimeException $e) {
            Notification::make()->danger()->title('Gagal memotong gambar')->body($e->getMessage())->send();

            return null;
        }

        return $this->mediaPayload($media);
    }

    /** Media library untuk dipilih ke widget. */
    public function mediaLibrary(string $type, string $search = ''): array
    {
        abort_unless(auth()->user()?->can('viewAny', MediaFile::class), 403);

        if ($type !== 'all' && ! array_key_exists($type, MediaFile::TYPE_LABELS)) {
            return [];
        }

        return MediaFile::query()
            ->when($type !== 'all', fn ($query) => $query->where('type', $type))
            ->when(filled($search), fn ($query) => $query->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], mb_substr($search, 0, 100)).'%'))
            ->latest()
            ->limit(60)
            ->get()
            ->map(fn (MediaFile $file): array => $this->mediaPayload($file))
            ->all();
    }

    // ------------------------------------------------------------------
    //  Filament actions (dibuka dari editor lewat $wire.mountAction)
    // ------------------------------------------------------------------

    public function publishContentAction(): Action
    {
        return PublishContentAction::make()->record(fn (): VideoProcessor => $this->processor());
    }

    /** Konfirmasi hapus page (modal Filament, bukan confirm() bawaan browser). */
    public function deletePageAction(): Action
    {
        return Action::make('deletePage')
            ->requiresConfirmation()
            ->color('danger')
            ->icon(Heroicon::OutlinedTrash)
            ->modalHeading(fn (array $arguments): string => 'Hapus "'.($this->findPage($arguments['page'] ?? 0)?->displayTitle() ?? 'page').'"?')
            ->modalDescription('Page beserta widget, masa berlaku, dan jadwalnya akan dihapus. File di Media library tidak ikut terhapus. Tindakan ini tidak bisa dibatalkan.')
            ->modalSubmitActionLabel('Ya, hapus')
            ->action(function (array $arguments): void {
                $page = $this->findPage($arguments['page'] ?? 0);
                abort_unless($page && auth()->user()?->can('delete', $page), 403);

                $page->delete();

                Notification::make()->success()->title('Page dihapus')->send();

                $this->dispatch('program-refresh', state: $this->freshPages());
            });
    }

    /**
     * Salin seluruh program (semua page, jadwal & masa berlaku) videotron ini ke videotron lain,
     * lalu (opsional) langsung kirim. Posisi & ukuran widget disesuaikan dengan resolusi tujuan.
     */
    public function copyProgramAction(): Action
    {
        return Action::make('copyProgram')
            ->label('Salin ke videotron lain')
            ->icon(Heroicon::OutlinedSquare2Stack)
            ->modalHeading('Salin program ke videotron lain')
            ->modalDescription(fn (): string => 'Semua page dari "'.$this->processor()->name.'" disalin ke videotron yang dipilih. Posisi & ukuran widget disesuaikan dengan resolusi masing-masing layar.')
            ->modalSubmitActionLabel('Salin')
            ->modalWidth('2xl')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('manageContent', $this->processor()))
            ->schema([
                CheckboxList::make('targets')
                    ->label('Videotron tujuan')
                    ->options(fn (): array => VideoProcessor::query()
                        ->whereKeyNot($this->processor()->id)
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (VideoProcessor $p): array => [
                            $p->id => $p->name.' · '.$p->canvasWidth().'×'.$p->canvasHeight().($p->is_active ? '' : ' (nonaktif)'),
                        ])
                        ->all())
                    ->bulkToggleable()
                    ->searchable()
                    ->columns(2)
                    ->required()
                    ->validationMessages(['required' => 'Pilih minimal satu videotron.']),

                Radio::make('mode')
                    ->label('Konten yang sudah ada di videotron tujuan')
                    ->options([
                        'replace' => 'Ganti semuanya dengan program ini',
                        'append' => 'Tambahkan di belakang konten yang ada',
                    ])
                    ->default('replace')
                    ->required(),

                Toggle::make('send_now')
                    ->label('Langsung kirim ke videotron tujuan')
                    ->default(true),
            ])
            ->action(function (array $data): void {
                $user = auth()->user();
                $copied = 0;
                $sent = 0;

                $targets = VideoProcessor::query()
                    ->whereKey($data['targets'] ?? [])
                    ->whereKeyNot($this->processor()->id)
                    ->get();

                foreach ($targets as $target) {
                    if (! $user->can('manageContent', $target)) {
                        continue;
                    }

                    VideotronContent::copyProgram($this->processor(), $target, ($data['mode'] ?? 'replace') === 'replace');
                    $copied++;

                    if (($data['send_now'] ?? false) && $target->is_active && $user->can('publish', $target)) {
                        $target->markPublishQueued();
                        PublishVideotronContent::dispatch($target, 'copy', $user->id);
                        $sent++;
                    }
                }

                Notification::make()
                    ->success()
                    ->title("Program disalin ke {$copied} videotron")
                    ->body($sent ? "{$sent} videotron sedang dikirimi konten. Lihat hasilnya di Riwayat Pengiriman." : null)
                    ->send();
            });
    }

    /** Unggah file baru langsung dari komputer lalu masukkan ke widget aktif. */
    public function uploadMediaAction(): Action
    {
        return Action::make('uploadMedia')
            ->label('Unggah media')
            ->modalHeading('Unggah media baru')
            ->modalDescription('File disimpan di Media library dan langsung ditambahkan ke widget yang dipilih.')
            ->modalSubmitActionLabel('Unggah')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('create', MediaFile::class))
            ->schema(fn (): array => MediaFileForm::fields())
            ->action(function (array $data, array $arguments): void {
                $media = MediaFile::create($data);

                $this->dispatch('program-media-uploaded', media: $this->mediaPayload($media), widget: $arguments['widget'] ?? null);

                Notification::make()->success()->title('Media diunggah')->body($media->name)->send();
            });
    }

    /** "View Schedule": masa berlaku & jam tayang page, plus Apply Schedule ke page lain. */
    public function pageScheduleAction(): Action
    {
        return Action::make('pageSchedule')
            ->label('Jadwal')
            ->modalHeading(fn (array $arguments): string => 'Jadwal · '.($this->findPage($arguments['page'] ?? 0)?->displayTitle() ?? 'Page'))
            ->modalSubmitActionLabel('Simpan jadwal')
            ->modalWidth('3xl')
            ->fillForm(function (array $arguments): array {
                $page = $this->findPage($arguments['page'] ?? 0);

                return [
                    'is_active' => $page?->is_active ?? true,
                    'valid_from' => $page?->valid_from?->toDateString(),
                    'valid_until' => $page?->valid_until?->toDateString(),
                    'schedules' => $page?->schedules ?? [],
                    'apply_to' => [],
                ];
            })
            ->schema(fn (array $arguments): array => [
                Toggle::make('is_active')
                    ->label('Page aktif')
                    ->inline(false),

                Grid::make(2)->schema([
                    DatePicker::make('valid_from')
                        ->label('Berlaku mulai')
                        ->native(false)
                        ->displayFormat('d M Y')
                        ->placeholder('Langsung'),

                    DatePicker::make('valid_until')
                        ->label('Berlaku sampai')
                        ->native(false)
                        ->displayFormat('d M Y')
                        ->placeholder('Tanpa batas')
                        ->rules([
                            fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                $from = $get('valid_from');

                                if (filled($value) && filled($from) && Carbon::parse($value)->lt(Carbon::parse($from))) {
                                    $fail('Tanggal akhir tidak boleh sebelum tanggal mulai.');
                                }
                            },
                        ]),
                ]),

                static::scheduleRepeater(),

                CheckboxList::make('apply_to')
                    ->label('Apply Schedule: terapkan juga ke page lain')
                    ->helperText('Masa berlaku & jam tayang di atas disalin ke page yang dicentang (jadwal lamanya diganti).')
                    ->options(fn (): array => $this->processor()->contents()->get()
                        ->reject(fn (VideotronContent $page): bool => $page->id === (int) ($arguments['page'] ?? 0))
                        ->mapWithKeys(fn (VideotronContent $page): array => [$page->id => "#{$page->sort_order} · {$page->displayTitle()}"])
                        ->all())
                    ->bulkToggleable()
                    ->searchable()
                    ->columns(2),
            ])
            ->action(function (array $data, array $arguments): void {
                $page = $this->findPage($arguments['page'] ?? 0);

                if (! $page) {
                    return;
                }

                $this->authorizePage($page);

                $schedule = [
                    'valid_from' => $data['valid_from'] ?: null,
                    'valid_until' => $data['valid_until'] ?: null,
                    'schedules' => VideotronContent::normalizeSchedules($data['schedules'] ?? []),
                ];

                $page->update($schedule + ['is_active' => (bool) $data['is_active']]);

                $others = $this->processor()->contents()
                    ->whereKey($data['apply_to'] ?? [])
                    ->whereKeyNot($page->id)
                    ->get()
                    ->filter(fn (VideotronContent $other): bool => (bool) auth()->user()?->can('update', $other));

                $others->each(fn (VideotronContent $other) => $other->update($schedule));

                Notification::make()
                    ->success()
                    ->title('Jadwal disimpan'.($others->isNotEmpty() ? " & diterapkan ke {$others->count()} page lain" : ''))
                    ->body(config('videotron.publishing.auto_sync', true)
                        ? 'Jika videotron sudah pernah dikirimi konten, perubahan jadwal dikirim ulang otomatis dalam ±1 menit.'
                        : null)
                    ->send();

                $this->dispatch('program-refresh', state: $this->freshPages());
            });
    }

    /**
     * Daftar jam tayang (boleh lebih dari satu), masing-masing dengan harinya sendiri.
     * Tanpa jam tayang = tayang sepanjang hari setiap hari.
     */
    public static function scheduleRepeater(): Repeater
    {
        return Repeater::make('schedules')
            ->label('Jam tayang')
            ->helperText('Kosongkan untuk tayang sepanjang hari setiap hari. Page tayang jika masuk ke salah satu jam tayang. Jam selesai lebih awal dari jam mulai = melewati tengah malam (mis. 22:00–02:00).')
            ->schema([
                TimePicker::make('start')
                    ->label('Mulai')
                    ->seconds(false)
                    ->native(false)
                    ->placeholder('00:00')
                    ->live(onBlur: true),

                TimePicker::make('end')
                    ->label('Selesai')
                    ->seconds(false)
                    ->native(false)
                    ->placeholder('24:00')
                    ->live(onBlur: true)
                    ->rules([
                        fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            $start = $get('start');

                            if (filled($value) && filled($start) && substr((string) $value, 0, 5) === substr((string) $start, 0, 5)) {
                                $fail('Jam selesai tidak boleh sama dengan jam mulai.');
                            }
                        },
                    ]),

                CheckboxList::make('days')
                    ->label('Setiap minggu')
                    ->options(VideotronContent::WEEKDAYS)
                    ->default(array_keys(VideotronContent::WEEKDAYS))
                    ->columns(7)
                    ->gridDirection('row')
                    ->bulkToggleable()
                    ->live()
                    ->required()
                    ->validationMessages(['required' => 'Pilih minimal satu hari.'])
                    ->columnSpanFull(),
            ])
            ->columns(2)
            ->defaultItems(0)
            ->maxItems(VideotronContent::MAX_SCHEDULE_SLOTS)
            ->addActionLabel('Tambah jam tayang')
            ->itemLabel(fn (array $state): string => VideotronContent::slotSummary($state))
            ->collapsible()
            ->cloneable()
            ->reorderable(false)
            ->columnSpanFull();
    }
}