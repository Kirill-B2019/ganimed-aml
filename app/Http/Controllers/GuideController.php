<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Http\Controllers;

use Illuminate\View\View;

class GuideController extends Controller
{
    public function __invoke(): View
    {
        return view('guide');
    }
}
