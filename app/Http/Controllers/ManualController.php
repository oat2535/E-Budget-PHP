<?php

namespace App\Http\Controllers;

use App\Services\UserManualService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The user manual: every section the signed-in user may read, on one page. */
class ManualController extends Controller
{
    public function index(Request $request, UserManualService $manual): View
    {
        return view('manual.index', ['sections' => $manual->sectionsFor($request)]);
    }
}
