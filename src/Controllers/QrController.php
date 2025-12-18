<?php


namespace Nobrainer\QrCode\Controllers;

use Nobrainer\QrCode\Dataobjects\QrCode;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\View\ArrayData;

class QrCodeController extends Controller
{
    private static $allowed_actions = [];

    public static $root_url = 'qr-code-handler/v1/';

    protected function init(): void
    {
        parent::init();
    }

    /**
     * @param HTTPRequest $request
     * @return string
     */
    public function index(HTTPRequest $request): string
    {
        $id = $this->request->param('id');

        $qr_code = QrCode::get()->filter([
            'ID' => $id
        ])->first();

        if($qr_code && $qr_code->exists()) {
            // OK, we have an active qr-code, count the visit
            $qr_code->Hits = $qr_code->Hits + 1;
            $qr_code->write();

            if ($qr_code->Active) {
                if ($qr_code->URL && $qr_code->URL != '') {
                    return $this->redirect($qr_code->URL, 302);
                }
                // Notice about missing destination URL
               echo "No link is defined";
            } else {
                // The card is not active, show the card so the client know what card to activate
                echo "This QR code is not active";
            }
        }

        return $this->redirect('/', 404);

    }

    public function inactive($qr_code): string
    {

        $arrayData = ArrayData::create([
            'Title' => 'This QR code is inactive',
            'QrCode' => $qr_code
        ]);

        die($qr_code);

        //return $this->customise(['Layout' => $this->customise($data)->renderWith(['Template\Path\From\templates\Layout\Coach_Message'])])->renderWith(['LinkieLinkSuspended']);

        return $arrayData->renderWith('LinkieLinkSuspended');
    }

}
