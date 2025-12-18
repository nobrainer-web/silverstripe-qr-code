<?php


namespace Nobrainer\QrCode\Admin;

use Nobrainer\QrCode\Dataobjects\QrCode;
use SilverStripe\Admin\ModelAdmin;

class QrAdmin extends ModelAdmin
{
    private static $url_segment = 'qr-code-admin';
    private static $menu_title = 'QR codes';

    private static $managed_models = [
        QrCode::class
    ];

}
