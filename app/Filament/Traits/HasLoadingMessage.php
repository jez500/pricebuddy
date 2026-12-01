<?php

namespace App\Filament\Traits;

use Illuminate\Contracts\View\View;

/**
 * A lazy widget shows a placeholder until it loads. Livewire renders the
 * placeholder() method of the widget. This trait replaces Filament's empty
 * pulsing section with a spinner above a message, in the same grid column.
 *
 * Override getLoadingMessage() to change the message.
 */
trait HasLoadingMessage
{
    public function placeholder(): View
    {
        return view('components.widget-loading', [
            'height' => $this->getPlaceholderHeight(),
            'message' => $this->getLoadingMessage(),
            ...$this->getPlaceholderData(),
        ]);
    }

    public function getLoadingMessage(): string
    {
        return __('Loading…');
    }
}
