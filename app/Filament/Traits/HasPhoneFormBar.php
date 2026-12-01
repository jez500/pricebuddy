<?php

namespace App\Filament\Traits;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;

/**
 * The header actions of a form page (create, edit, settings).
 *
 * On a phone the header actions sit in a bar at the bottom of the screen. The
 * bar holds the form's submit button, which is the main task of the page, and
 * a "More" menu with the other actions. On a desktop the header shows the
 * page's actions as before, and the submit button stays under the form.
 *
 * A page lists its actions in formHeaderActions(), not getHeaderActions().
 */
trait HasPhoneFormBar
{
    /**
     * The page's own header actions. The trait calls this method twice: once
     * for the desktop header and once for the phone menu. Return new action
     * objects on each call.
     *
     * @return array<Action>
     */
    protected function formHeaderActions(): array
    {
        return [];
    }

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        $desktop = array_map(
            fn (Action $action): Action => $action->extraAttributes(['class' => 'pb-desktop-only'], merge: true),
            $this->formHeaderActions(),
        );

        // The menu copies need their own names, so each action has one name on the
        // page. The desktop actions keep the shortcuts, so one key press runs once.
        $menu = array_map(
            fn (Action $action): Action => $action->name($action->getName().'_menu')->keyBindings(null),
            $this->formHeaderActions(),
        );

        $actions = [...$desktop, $this->phoneSubmitAction()];

        if ($menu !== []) {
            $actions[] = ActionGroup::make($menu)
                ->label(__('More'))
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->button()
                ->dropdownPlacement('top-end')
                ->extraAttributes(['class' => 'pb-phone-only pb-phone-menu']);
        }

        return $actions;
    }

    /**
     * A copy of the form's submit button for the phone bar. The header is
     * outside the form, so the button names the form by its id. The footer
     * button keeps the Ctrl+S shortcut, so this copy has none.
     */
    protected function phoneSubmitAction(): Action
    {
        return $this->getSubmitFormAction()
            ->name('submit_phone_bar')
            ->formId('form')
            ->keyBindings(null)
            ->extraAttributes(['class' => 'pb-phone-only'], merge: true);
    }
}
