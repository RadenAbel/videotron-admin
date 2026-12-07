<?php

namespace Tests\Unit;

use App\Rules\VideotronIp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VideotronIpTest extends TestCase
{
    private const NETWORK = '10.101.0.0/16';

    public static function validIps(): array
    {
        return [
            ['10.101.0.1'],
            ['10.101.1.20'],
            ['10.101.200.199'],
            ['10.101.255.254'],
        ];
    }

    public static function invalidIps(): array
    {
        return [
            'network address' => ['10.101.0.0'],
            'broadcast address' => ['10.101.255.255'],
            'beda subnet' => ['10.102.1.1'],
            'jaringan lain' => ['192.168.1.10'],
            'oktet > 255' => ['10.101.256.1'],
            'leading zero' => ['10.101.01.1'],
            'leading zero oktet pertama' => ['010.101.1.1'],
            'spasi di depan' => [' 10.101.1.1'],
            'newline di belakang' => ["10.101.1.1\n"],
            'kurang oktet' => ['10.101.1'],
            'notasi CIDR' => ['10.101.1.1/24'],
            'teks' => ['videotron'],
            'kosong' => [''],
            'bukan string' => [167837953],
            'null' => [null],
        ];
    }

    #[DataProvider('validIps')]
    public function test_accepts_ips_inside_videotron_network(string $ip): void
    {
        $this->assertNull(VideotronIp::check($ip, self::NETWORK));
    }

    #[DataProvider('invalidIps')]
    public function test_rejects_invalid_or_foreign_ips(mixed $ip): void
    {
        $this->assertNotNull(VideotronIp::check($ip, self::NETWORK));
    }

    public function test_rejects_when_network_config_is_broken(): void
    {
        $this->assertNotNull(VideotronIp::check('10.101.1.1', 'bukan-cidr/99'));
    }
}