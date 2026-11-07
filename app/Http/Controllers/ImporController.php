<?php

namespace App\Http\Controllers;

use App\Services\ImportService;
use App\Support\Shell;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ImporController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Impor/Index', Shell::props() + ['types' => ImportService::TYPES]);
    }

    public function template(string $type)
    {
        abort_unless(isset(ImportService::TEMPLATES[$type]), 404);

        return response(ImportService::TEMPLATES[$type], 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"templat-{$type}.csv\"",
        ]);
    }

    public function store(Request $request, ImportService $service): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ImportService::TYPES))],
            'file' => ['required', 'file', 'max:5120', 'extensions:csv,txt'],
        ], ['file.max' => 'File terlalu besar (maksimal 5 MB).', 'file.extensions' => 'Unggah file .csv.']);

        $result = $service->import($data['type'], (string) file_get_contents($request->file('file')->getRealPath()), $request->user());

        return back()->with('importResult', $result + ['type' => $data['type']]);
    }
}
