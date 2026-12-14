<?php


namespace Nobrainer\QrCode\Controllers;

use Nobrainer\QrCode\Admin\QrAdmin;
use Nobrainer\QrCode\Dataobjects\QrCode;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Security\Permission;

/**
 * Handles scans of QR codes.
 *
 * - qr-code-handler/v2/{Hash}: current links.
 * - qr-code-handler/v1/{ID}: old links on printed codes. Only answers for codes that
 *   allow it (see QrCode::legacyIdAllowed()); all other IDs give the same 404 as an
 *   unknown code, so new codes cannot be found by guessing IDs.
 */
class QrCodeController extends Controller
{
    private static $allowed_actions = [];

    public static $root_url = 'qr-code-handler/v1/';

    public static $root_url_v2 = 'qr-code-handler/v2/';

    public function index(HTTPRequest $request): HTTPResponse
    {
        $qr_code = $this->findCode($request);

        if (!$qr_code) {
            return $this->notFound();
        }

        $qr_code->registerHit();

        if ($qr_code->Active && $qr_code->URL) {
            $response = $this->redirect($qr_code->URL, 302);
            $response->addHeader('X-Robots-Tag', 'noindex');
            return $response;
        }

        // Only CMS users get to know why a known code does not redirect,
        // so the client can see which code to activate or give a URL.
        if (Permission::check('CMS_ACCESS_' . QrAdmin::class)) {
            $message = $qr_code->Active
                ? _t('qrcode.no_link', 'No link is defined for this QR code')
                : _t('qrcode.inactive', 'This QR code is not active');
            return $this->plainResponse(sprintf('%s (#%d %s)', $message, $qr_code->ID, $qr_code->Title), 404);
        }

        return $this->notFound();
    }

    protected function findCode(HTTPRequest $request): ?QrCode
    {
        $hash = (string) $request->param('hash');
        if ($hash !== '') {
            return QrCode::get()->filter('Hash', $hash)->first();
        }

        $id = (string) $request->param('id');
        if ($id !== '' && ctype_digit($id)) {
            $qr_code = QrCode::get()->byID((int) $id);
            if ($qr_code && $qr_code->legacyIdAllowed()) {
                return $qr_code;
            }
        }

        return null;
    }

    protected function notFound(): HTTPResponse
    {
        return $this->plainResponse(_t('qrcode.not_found', 'QR code not found'), 404);
    }

    protected function plainResponse(string $body, int $status): HTTPResponse
    {
        $response = HTTPResponse::create($body, $status);
        $response->addHeader('Content-Type', 'text/plain; charset=utf-8');
        $response->addHeader('X-Robots-Tag', 'noindex');
        return $response;
    }
}
