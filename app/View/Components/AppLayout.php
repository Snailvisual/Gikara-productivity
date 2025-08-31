<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        // Baris ini memberitahu Laravel untuk menggunakan file layouts.app sebagai tampilan
        return view('layouts.app');
    }
}
