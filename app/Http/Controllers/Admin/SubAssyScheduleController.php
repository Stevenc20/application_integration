<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

class SubAssyScheduleController extends Controller
{
    public function index()
    {
        return view('sub_assy.schedule');
    }
}
