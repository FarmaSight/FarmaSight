<?php

namespace Tests\Feature;

use App\Models\WeatherForecast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherServiceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/bmkg_sample.json')), true);
    }

    public function test_fetch_command_stores_normalized_and_raw_forecast(): void
    {
        config(['farmasight.bmkg.adm4' => '31.71.01.1001']);
        Http::fake(['api.bmkg.go.id/*' => Http::response($this->fixture())]);

        $this->artisan('farmasight:fetch-bmkg')->assertSuccessful();

        $f = WeatherForecast::firstOrFail();
        $this->assertSame('31.71.01.1001', $f->adm4);
        $this->assertSame('none', $f->trigger_level);
        $this->assertCount(3, $f->summary['days']);
        $this->assertSame('Gambir', $f->raw['lokasi']['desa']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'prakiraan-cuaca') && $r['adm4'] === '31.71.01.1001');
    }

    public function test_failure_keeps_previous_forecast(): void
    {
        config(['farmasight.bmkg.adm4' => '31.71.01.1001']);
        Http::fake(['api.bmkg.go.id/*' => Http::sequence()->push($this->fixture())->push('error', 500)->push('error', 500)->push('error', 500)]);

        $this->artisan('farmasight:fetch-bmkg')->assertSuccessful();
        $this->artisan('farmasight:fetch-bmkg')->assertFailed();

        $this->assertSame(1, WeatherForecast::count());   // data lama tidak dihapus
    }

    public function test_refuses_without_valid_adm4(): void
    {
        config(['farmasight.bmkg.adm4' => null]);
        Http::fake();

        $this->artisan('farmasight:fetch-bmkg')->assertFailed();
        Http::assertNothingSent();
    }
}
