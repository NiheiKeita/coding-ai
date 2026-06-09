<?php

namespace App\Http\Controllers;

use App\Models\Repository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RepositoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('repositories/index', [
            'repositories' => Repository::query()
                ->latest()
                ->get(['id', 'name', 'git_url', 'default_branch', 'description']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:repositories,name'],
            'git_url' => ['required', 'string', 'max:512'],
            'default_branch' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        Repository::create($validated);

        return redirect()->route('repositories.index');
    }

    public function update(Request $request, Repository $repository): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:repositories,name,'.$repository->id],
            'git_url' => ['required', 'string', 'max:512'],
            'default_branch' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $repository->update($validated);

        return redirect()->route('repositories.index');
    }

    public function destroy(Repository $repository): RedirectResponse
    {
        $repository->delete();

        return redirect()->route('repositories.index');
    }
}
