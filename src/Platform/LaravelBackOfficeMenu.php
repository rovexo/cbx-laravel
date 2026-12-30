<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Rovexo\CbxCore\Framework\Platform\BackOfficeMenu;

/**
 * Where CBX's menu is in the back office: in the side bar of the package's frame, which prints CBX's own menu view
 * there (LaravelDelivery, the view cbx::parts.frame-sidebar). CBX then prints none beside its screens.
 *
 * Without the frame (`back_office_frame` false in config/cbx.php, for an application with a back-office layout of
 * its own) the menu is where CBX puts it by itself: in a column beside the screen.
 */
class LaravelBackOfficeMenu implements BackOfficeMenu
{
    public function getPlace(): string
    {
        return (config('cbx.back_office_frame', true) === false) ? self::PLACE_COLUMN : self::PLACE_HOST;
    }
}
