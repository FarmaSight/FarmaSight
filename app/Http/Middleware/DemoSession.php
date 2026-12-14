<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class DemoSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $directory = sys_get_temp_dir().'/farmasight-sessions';
        if (! is_dir($directory) && ! mkdir($directory, 0700) && ! is_dir($directory)) {
            abort(503);
        }

        $id = hash('sha256', $request->session()->getId());
        $database = $directory.'/'.$id.'.sqlite';
        if (! is_file($database)) {
            $this->initialize($directory, $database);
        }
        touch($database);
        config(['database.connections.sqlite.database' => $database]);
        DB::purge('sqlite');

        $visitor = User::where('role', 'petugas')->where('active', true)->firstOrFail();
        Auth::setUser($visitor);
        Inertia::share('publicDemo', true);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** Setiap sesi memakai salinan data sintetis. Batasi pemakaian disk sementara di setiap instance. */
    private function initialize(string $directory, string $database): void
    {
        $lock = fopen($directory.'/init.lock', 'c');
        abort_unless($lock && flock($lock, LOCK_EX), 503);

        try {
            if (is_file($database)) {
                return;
            }
            $active = 0;
            foreach (glob($directory.'/*.sqlite') as $file) {
                if (filemtime($file) < time() - 1800) {
                    unlink($file);
                } else {
                    $active++;
                }
            }
            abort_if($active >= 256, 503, 'Demo sedang penuh. Coba lagi nanti.');
            $temporary = $directory.'/seed.tmp';
            abort_unless(copy(database_path('demo.sqlite'), $temporary) && rename($temporary, $database), 503);
        } finally {
            fclose($lock);
        }
    }
}
