<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Klien HTTP ke layanan AI FarmaSight (FastAPI). Melempar RequestException bila gagal. */
class FarmaSightClient
{
    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('farmasight.url'), '/'))
            ->withHeaders(['X-API-Key' => (string) config('farmasight.key')])
            ->acceptJson()
            ->timeout(config('farmasight.timeout'));
    }

    public function health(): bool
    {
        try {
            return Http::baseUrl(rtrim(config('farmasight.url'), '/'))->timeout(5)->get('/health')->ok();
        } catch (\Throwable) {
            return false;
        }
    }

    public function predictions(array $payload): array
    {
        return $this->http()->post('/v1/predictions', $payload)->throw()->json();
    }

    public function associations(array $payload): array
    {
        return $this->http()->post('/v1/associations', $payload)->throw()->json();
    }

    public function backtest(array $payload): array
    {
        return $this->http()->post('/v1/backtest', $payload)->throw()->json();
    }

    public function demoDataset(int $drugs = 15, int $weeks = 78): array
    {
        return $this->http()->get('/v1/demo/dataset', ['drugs' => $drugs, 'weeks' => $weeks])->throw()->json();
    }

    public function demoTransactions(int $n = 2000): array
    {
        return $this->http()->get('/v1/demo/transactions', ['n' => $n])->throw()->json();
    }
}
