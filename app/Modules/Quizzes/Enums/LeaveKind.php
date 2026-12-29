<?php

namespace App\Modules\Quizzes\Enums;

/** How someone left an open quiz. */
enum LeaveKind: string
{
    case Tab = 'tab';
    case Window = 'window';
    case FullScreen = 'full_screen';
    /** The page was closed, loaded again or left by a link. */
    case Page = 'page';
    /** The quiz was taken over on another device. */
    case Device = 'device';

    /** Noticed only when the person is back already. */
    public function isOver(): bool
    {
        return $this === self::Page || $this === self::Device;
    }
}
