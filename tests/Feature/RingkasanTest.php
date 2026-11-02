<?php

namespace Tests\Feature;

use App\Models\PredictionRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RingkasanTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/ringkasan')->assertRedirect('/login');
    }

    public function test_shows_empty_state_before_first_prediction(): void
    {
        $this->actingAs(User::factory()->create())->get('/ringkasan')
            ->assertInertia(fn (Assert $p) => $p->component('Ringkasan')->where('hasData', false));
    }

    public function test_renders_latest_prediction_run(): void
    {
        $result = json_decode(file_get_contents(base_path('tests/Fixtures/predictions.json')), true);
        PredictionRun::create(['horizon_days' => 14, 'drug_count' => 15, 'result' => $result]);

        $this->actingAs(User::factory()->create())->get('/ringkasan')
            ->assertInertia(fn (Assert $p) => $p
                ->component('Ringkasan')
                ->where('hasData', true)
                ->has('kpis', 4)
                ->where('priority.riskLabel', 'Tinggi')
                ->has('review', 3));
    }
}
