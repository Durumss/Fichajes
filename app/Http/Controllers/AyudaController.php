<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class AyudaController extends Controller
{
    public function index(): View
    {
        return view('ayuda.index');
    }
}