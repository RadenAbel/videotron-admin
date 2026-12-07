<?php

namespace Tests\Unit;

use App\Support\Mp4Duration;
use PHPUnit\Framework\TestCase;

class Mp4DurationTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    private function box(string $type, string $data): string
    {
        return pack('N', 8 + strlen($data)).$type.$data;
    }

    private function write(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mp4');
        file_put_contents($path, $bytes);

        return $this->files[] = $path;
    }

    public function test_reads_version_0_mvhd(): void
    {
        $mvhd = $this->box('mvhd', "\x00\x00\x00\x00".pack('N', 0).pack('N', 0).pack('N', 1000).pack('N', 15500).str_repeat("\x00", 80));
        $file = $this->write($this->box('ftyp', 'mp42').$this->box('moov', $this->box('udta', 'xx').$mvhd).$this->box('mdat', 'data'));

        $this->assertSame(15500, Mp4Duration::milliseconds($file));
    }

    public function test_reads_version_1_mvhd_after_large_mdat(): void
    {
        $mvhd = $this->box('mvhd', "\x01\x00\x00\x00".pack('J', 0).pack('J', 0).pack('N', 90000).pack('J', 652500).str_repeat("\x00", 80));
        $mdat = pack('N', 1).'mdat'.pack('J', 16 + 50).str_repeat("\x02", 50);
        $file = $this->write($this->box('ftyp', 'qt  ').$mdat.$this->box('moov', $mvhd));

        $this->assertSame(7250, Mp4Duration::milliseconds($file));
    }

    public function test_returns_null_for_non_mp4_or_broken_files(): void
    {
        $this->assertNull(Mp4Duration::milliseconds($this->write("\x1A\x45\xDF\xA3".str_repeat("\x00", 100))));
        $this->assertNull(Mp4Duration::milliseconds($this->write($this->box('ftyp', 'mp42').pack('N', 3).'moov')));
        $this->assertNull(Mp4Duration::milliseconds('/tidak/ada.mp4'));
    }
}