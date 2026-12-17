<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

/**
 * Compatibility redirects for the retired standalone reporter manager.
 * Reporter accounts and their profile metadata are managed in User Management.
 */
class ReporterController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('user-management.index', 'reporter');
    }

    public function store(): RedirectResponse
    {
        return redirect()->route('user-management.index', 'reporter');
    }

    public function update(): RedirectResponse
    {
        return redirect()->route('user-management.index', 'reporter');
    }
}
