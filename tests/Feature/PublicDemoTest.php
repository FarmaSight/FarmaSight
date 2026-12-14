<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class PublicDemoTest extends TestCase
{
    public function createApplication()
    {
        define('FARMASIGHT_PUBLIC_DEMO', true);

        return parent::createApplication();
    }

    public function test_demo_opens_as_staff_and_restricts_admin_and_account_routes(): void
    {
        $directory = sys_get_temp_dir().'/farmasight-test-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $seed = $directory.'/demo.sqlite';
        touch($seed);
        config(['database.connections.sqlite.database' => $seed]);
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        User::factory()->create(['role' => 'petugas', 'active' => true]);
        DB::purge('sqlite');
        $this->app->useDatabasePath($directory);
        $this->withoutVite();

        try {
            $this->get('/ringkasan')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Ringkasan')
                ->where('publicDemo', true)
                ->where('isAdmin', false)
                ->where('auth.user.role', 'petugas'));
            $this->get('/pengaturan')->assertForbidden();
            $this->get('/pengguna')->assertForbidden();
            $this->get('/profile')->assertNotFound();
            $this->get('/register')->assertNotFound();
            $this->get('/api/v1/drugs')->assertNotFound();
            $this->post('/demo/reset')->assertRedirect(route('ringkasan'));
        } finally {
            DB::purge('sqlite');
            unlink($seed);
            rmdir($directory);
        }
    }
}
