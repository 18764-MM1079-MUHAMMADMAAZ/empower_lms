<?php

namespace App\Support;

/**
 * For the actions of a Livewire form. Unlike an ordinary request, Livewire passes on the spaces around
 * a value, and a value of only spaces is neither empty nor a date, a number or a choice.
 */
trait TrimsInput
{
    protected function trimInput(string ...$properties): void
    {
        foreach ($properties as $property) {
            $this->{$property} = trim($this->{$property});
        }
    }
}
