<?php

namespace App\View\Components;

use App\Models\Product;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class ProductCard extends Component
{
    /**
     * One product can show in more than one place on a page. The placement
     * names the place, so each card has its own comparison dialog.
     */
    public function __construct(
        public Product $product,
        public bool $draggable = false,
        public string $placement = 'section',
    ) {}

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {

        return view('components.product-card');
    }
}
