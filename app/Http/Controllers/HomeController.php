<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class HomeController extends Controller
{
    // Menampilkan beranda
    public function index(): View
    {
        return view('home');
    }
}
