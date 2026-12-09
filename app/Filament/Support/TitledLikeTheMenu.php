<?php

namespace App\Filament\Support;

/**
 * A list page is called what the side menu calls it ("Logins", not "Login Events"),
 * so what was clicked is what opens.
 */
trait TitledLikeTheMenu
{
    public function getTitle(): string
    {
        return static::getResource()::getNavigationLabel();
    }
}
