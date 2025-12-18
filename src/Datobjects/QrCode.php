<?php

namespace Nobrainer\QrCode\Dataobjects;

use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QROptions;
use Nobrainer\App\Misc\Helper;
use Nobrainer\QrCode\Controllers\QrCodeController;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\RequiredFields;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;
use SilverStripe\Security\RandomGenerator;
use SilverStripe\Security\Security;

class QrCode extends DataObject
{

    private static $table_name = 'QrCode';

    private static $db = [
        'Active' => 'Boolean(1)',
        'Title'  => 'Varchar',
        'URL'    => 'Varchar(256)',
        'Hits'   => 'Int'
    ];

    private static $summary_fields = [
        'ID'          => 'ID',
        'Active.Nice' => 'Active',
        'Title'       => 'Title',
        //'AbsoluteLink' => 'AbsoluteLink',
        'URL'         => 'TargetURL',
        'Hits'        => 'Hits'
    ];

    private static $searchable_fields = [
        'ID',
        'Title',
        'URL'
    ];

    private static $has_one = [
        'CreatedBy' => Member::class
    ];

    private static $has_many = [];

    private static $owns = [];

    private static $defaults = [];

    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->removeByName(['Title', 'URL', 'Hash', 'Hits', 'CreatedByID']);

        $members = Member::get()->map()->toArray();
        $endpoint_link = _t('qrcode.test_link', 'Test link: ') . '<a target="_blank" href="' . $this->AbsoluteLink() . '">' . $this->AbsoluteLink() . '</a>';

        if ($this->URL) {
            $link = '<img width="200" src="' . (new \chillerlan\QRCode\QRCode())->render($this->AbsoluteLink()) . '" alt="QR Code" />';
            $link .= '<p>' . _t('qrcode.download_info', 'Right click image and choose download') . '</p>';
        } else {
            $link = '<p>' . _t('qrcode.missing_url', 'Set a URL and save to show QR Code here') . '</p>';
        }

        $fields->addFieldsToTab('Root.Main', [
            TextField::create('Title', _t('qrcode.title', 'Title')),
            TextField::create('URL', 'URL')->setDescription(_t('qrcode.url_description', 'Use this link to build your URL with campaign tracking codes: <a href="https://ga-dev-tools.google/campaign-url-builder/" target="_blank">https://ga-dev-tools.google/campaign-url-builder/</a>"')),
            DropdownField::create('CreatedByID', 'Creator', $members, $this->CreatedByID)->performReadonlyTransformation(),
            ReadonlyField::create('Hits'),
            Helper::createInfoboxField($endpoint_link),
            LiteralField::create('QrCodeImage', $link)
        ]);

        return $fields;
    }

    public function onBeforeWrite()
    {
        if (!$this->isInDB()) {

            if (Security::getCurrentUser()) {
                $currentUserID = Member::get()->byID(Security::getCurrentUser()->ID);
                if ($currentUserID) {
                    $this->CreatedByID = $currentUserID->ID;
                }
            }
        }
        parent::onBeforeWrite();
    }

    public function getCMSValidator()
    {
        return RequiredFields::create(['Title']);
    }


    public function Link(): string
    {
        return Controller::join_links(QrCodeController::$root_url, $this->ID);
    }

    public function AbsoluteLink(): string
    {
        return Director::absoluteURL($this->Link());
    }
}
