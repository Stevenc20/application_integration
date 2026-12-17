<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

class SubAssyScheduleController extends Controller
{
    public function index()
    {
        return view('admin.schedule_sub_assy');
    }
}
