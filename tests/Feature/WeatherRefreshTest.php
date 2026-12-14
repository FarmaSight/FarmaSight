<?php

namespace Tests\Feature;

use App\Models\WeatherForecast;
use App\Services\WeatherService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherRefreshTest extends TestCase
{
    use RefreshDatabase;

    private function fake(): void
    {
        Http::fake(['api.bmkg.go.id/*' => Http::response(json_decode(file_get_contents(__DIR__.'/../Fixtures/bmkg_sample.json'), true), 200)]);
    }

    public function test_refresh_stores_forecast_history(): void
    {
        $this->fake();
        Settings::set('bmkg_adm4', '31.71.01.1001');
        $f = app(WeatherService::class)->refresh();
        $this->assertSame(1, WeatherForecast::count());
        $this->assertSame('Gambir', $f->summary['location']['desa']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'adm4=31.71.01.1001'));
    }

    public function test_refresh_without_location_explains_what_to_do(): void
    {
        $this->expectExceptionMessage('Pengaturan');
        app(WeatherService::class)->refresh();
    }

    public function test_needs_refresh_only_when_old(): void
    {
        $this->fake();
        Settings::set('bmkg_adm4', '31.71.01.1001');
        $svc = app(WeatherService::class);
        $this->assertTrue($svc->needsRefresh());
        $svc->refresh();
        $this->assertFalse($svc->needsRefresh());
        WeatherForecast::query()->update(['fetched_at' => now()->subHours(4)]);
        $this->assertTrue($svc->needsRefresh());
    }

    public function test_failed_fetch_keeps_old_data(): void
    {
        $sample = json_decode(file_get_contents(__DIR__.'/../Fixtures/bmkg_sample.json'), true);
        Http::fake(['api.bmkg.go.id/*' => Http::sequence()->push($sample)->pushStatus(500)->pushStatus(500)]);
        Settings::set('bmkg_adm4', '31.71.01.1001');
        $service = app(WeatherService::class);
        $original = $service->refresh();

        try {
            $service->refresh();
            $this->fail('Permintaan BMKG seharusnya gagal.');
        } catch (RequestException $exception) {
            $this->assertSame(500, $exception->response->status());
        }
        $this->assertDatabaseCount('weather_forecasts', 1);
        $this->assertTrue($original->is(WeatherForecast::sole()));
    }
}
