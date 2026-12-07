<?php

namespace App\Services\Vnnox;

use App\Models\VideoProcessor;
use App\Rules\VideotronIp;

/**
 * Membuat data videotron dari player yang terdaftar di VNNOX.
 *
 * - Player yang sudah terhubung ke videotron lain dilewati (tidak dobel).
 * - IP dari VNNOX hanya dipakai jika berada di jaringan videotron
 *   (mis. 10.101.x.x) dan belum dipakai videotron lain; selain itu dikosongkan.
 */
class VnnoxPlayerImporter
{
    public function __construct(private readonly VnnoxClient $client)
    {
    }

    /**
     * Player VNNOX yang belum terhubung ke videotron mana pun.
     *
     * @return list<array{playerId: string, name: ?string, sn: ?string, ip: ?string, online: bool, lastOnlineTime: ?string}>
     */
    public function unlinkedPlayers(): array
    {
        $linked = VideoProcessor::query()
            ->whereNotNull('vnnox_player_id')
            ->pluck('vnnox_player_id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        return array_values(array_filter(
            $this->client->players(),
            fn (array $player): bool => ! in_array($player['playerId'], $linked, true),
        ));
    }

    /**
     * @param  list<string>  $playerIds
     * @return array{created: list<VideoProcessor>, skipped: list<string>}
     */
    public function import(array $playerIds): array
    {
        $created = [];
        $skipped = [];
        $wanted = array_map('strval', $playerIds);

        foreach ($this->unlinkedPlayers() as $player) {
            if (! in_array($player['playerId'], $wanted, true)) {
                continue;
            }

            $name = $player['name'] ?: ('Player '.($player['sn'] ?? $player['playerId']));

            $processor = new VideoProcessor([
                'name' => mb_substr($name, 0, 100),
                'brand' => 'novastar',
                'ip_address' => $this->usableIp($player['ip']),
                'vnnox_player_id' => $player['playerId'],
                'vnnox_player_name' => mb_substr(implode(' · ', array_filter([
                    $player['name'] ?? $player['playerId'],
                    $player['sn'] ? 'SN '.$player['sn'] : null,
                ])), 0, 150),
                'is_active' => true,
            ]);

            $processor->save();
            $created[] = $processor;
        }

        $createdIds = array_map(fn (VideoProcessor $p): string => (string) $p->vnnox_player_id, $created);

        foreach ($wanted as $id) {
            if (! in_array($id, $createdIds, true)) {
                $skipped[] = $id;
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    private function usableIp(?string $ip): ?string
    {
        if (blank($ip) || VideotronIp::check($ip, (string) config('videotron.allowed_network')) !== null) {
            return null;
        }

        return VideoProcessor::query()->where('ip_address', $ip)->exists() ? null : $ip;
    }
}