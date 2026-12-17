<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\DailyProduction;

class DashboardController extends Controller
{
    public function index()
    {
        $dept = strtolower(trim((string) (auth()->user()?->department ?? '')));
        if (str_contains($dept, 'sub assy') || str_contains($dept, 'sub_assy') || str_contains($dept, 'produksi')) {
            return view('sub_assy.dashboard');
        }

        return view('admin.dashboard');
    }
}
