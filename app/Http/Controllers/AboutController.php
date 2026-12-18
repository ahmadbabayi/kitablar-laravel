<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class AboutController extends Controller
{
    /**
     * Public page describing Kitablar and what visitors can do on the site.
     */
    public function show(): View
    {
        return view('about');
    }
}
