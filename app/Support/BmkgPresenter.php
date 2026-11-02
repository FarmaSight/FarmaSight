<?php

namespace App\Support;

/** Props cuaca BMKG untuk layar Peringatan cuaca dan pop-up di Ringkasan. */
final class BmkgPresenter
{
    /** @param array|null $row ['summary' => hasil Bmkg::normalize, 'fetched_at' => ISO-8601] atau null bila belum pernah diambil */
    public static function make(?array $row, array $predResult, array $rules, array $watchlist, array $stocks,
        \DateTimeInterface $now, int $staleHours = 12): array
    {
        if (! $row) {
            return ['connected' => false, 'stale' => false, 'fetchedAt' => null, 'location' => null, 'days' => [],
                'trigger' => null, 'related' => [], 'source' => Bmkg::SOURCE];
        }
        $n = $row['summary'];
        $fetched = new \DateTimeImmutable($row['fetched_at']);
        // Dievaluasi ulang dari ringkasan tersimpan agar perubahan ambang langsung berlaku.
        $trigger = Bmkg::evaluate($n, $rules);

        return [
            'connected' => true,
            'stale' => ($now->getTimestamp() - $fetched->getTimestamp()) > $staleHours * 3600,
            'fetchedAt' => $fetched->format(\DateTimeInterface::ATOM),
            'location' => $n['location'],
            'days' => $n['days'],
            'trigger' => $trigger,
            'related' => Bmkg::related($predResult, $watchlist, $stocks),
            'source' => Bmkg::SOURCE,
        ];
    }
}
