<?php

namespace App\Filament\Actions;

use Filament\Actions\ActionGroup;
use Filament\Actions\Action;

/**
 * The one "Actions" menu at the end of each table row. Every list table uses
 * it, so each row offers its actions in the same place and the same way.
 */
class RowActionMenu
{
    /**
     * @param  array<int, Action|ActionGroup>  $actions
     */
    public static function make(array $actions): ActionGroup
    {
        return ActionGroup::make($actions)
            ->label(__('Actions'))
            ->icon('heroicon-m-ellipsis-horizontal')
            ->color('gray');
    }
}
