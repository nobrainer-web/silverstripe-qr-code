<?php

namespace Nobrainer\QrCode\Dataobjects;

use Nobrainer\App\Misc\Helper;
use Nobrainer\QrCode\Controllers\QrCodeController;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\LiteralField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\RequiredFields;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\Queries\SQLUpdate;
use SilverStripe\Security\Member;
use SilverStripe\Security\Security;

/**
 * A QR code that redirects to a URL.
 *
 * Links use an unguessable hash: qr-code-handler/v2/{Hash}.
 * Codes created before the hash existed are printed with qr-code-handler/v1/{ID}.
 * Those keep working while AllowLegacyId is set; dev/build sets it for all of them.
 */
class QrCode extends DataObject
{

    private static $table_name = 'QrCode';

    /**
     * Length of the generated hash in hex characters (12 = 48 bits).
     */
    private static $hash_length = 12;

    private static $db = [
        'Active'        => 'Boolean(1)',
        'Title'         => 'Varchar',
        'URL'           => 'Varchar(256)',
        'Hits'          => 'Int',
        'Hash'          => 'Varchar(32)',
        'AllowLegacyId' => 'Boolean(0)',
    ];

    // Not a unique index: existing rows have no hash until requireDefaultRecords() runs,
    // and a unique index could make dev/build fail. Uniqueness is ensured in generateUniqueHash().
    private static $indexes = [
        'Hash' => true,
    ];

    private static $summary_fields = [
        'ID'          => 'ID',
        'Active.Nice' => 'Active',
        'Title'       => 'Title',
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

    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->removeByName(['Title', 'URL', 'Hash', 'Hits', 'CreatedByID', 'AllowLegacyId']);

        $members = Member::get()->map()->toArray();

        $fields->addFieldsToTab('Root.Main', [
            TextField::create('Title', _t('qrcode.title', 'Title')),
            TextField::create('URL', 'URL')->setDescription(_t('qrcode.url_description', 'Use this link to build your URL with campaign tracking codes: <a href="https://ga-dev-tools.google/campaign-url-builder/" target="_blank">https://ga-dev-tools.google/campaign-url-builder/</a>"')),
            DropdownField::create('CreatedByID', 'Creator', $members, $this->CreatedByID)->performReadonlyTransformation(),
            ReadonlyField::create('Hits'),
        ]);

        // Only codes from before the hash have an old ID link that may be printed somewhere.
        if ($this->AllowLegacyId) {
            $fields->addFieldToTab('Root.Main', CheckboxField::create('AllowLegacyId', _t('qrcode.allow_legacy_id', 'Old link with ID works'))
                ->setDescription(_t('qrcode.allow_legacy_id_description', 'This code was created before secure links. Printed copies use the old link with the ID. Only turn this off when no printed copies with the old link are in use anymore. It cannot be turned on again.')));
        }

        if ($this->isInDB()) {
            $endpoint_link = _t('qrcode.test_link', 'Test link: ') . '<a target="_blank" href="' . $this->AbsoluteLink() . '">' . $this->AbsoluteLink() . '</a>';
            if ($this->AllowLegacyId) {
                $endpoint_link .= '<br>' . _t('qrcode.legacy_link', 'Old link (printed codes): ') . '<a target="_blank" href="' . $this->AbsoluteLegacyLink() . '">' . $this->AbsoluteLegacyLink() . '</a>';
            }
            $fields->addFieldToTab('Root.Main', Helper::createInfoboxField($endpoint_link));
        }

        if ($this->URL && $this->isInDB()) {
            $link = '<img width="200" src="' . (new \chillerlan\QRCode\QRCode())->render($this->AbsoluteLink()) . '" alt="QR Code" />';
            $link .= '<p>' . _t('qrcode.download_info', 'Right click image and choose download') . '</p>';
        } else {
            $link = '<p>' . _t('qrcode.missing_url', 'Set a URL and save to show QR Code here') . '</p>';
        }
        $fields->addFieldToTab('Root.Main', LiteralField::create('QrCodeImage', $link));

        return $fields;
    }

    public function onBeforeWrite()
    {
        if (!$this->isInDB()) {
            // Only new codes get a hash here. Existing codes without a hash are handled in
            // requireDefaultRecords(), so a save in the CMS never changes a printed link.
            if (!$this->Hash) {
                $this->Hash = static::generateUniqueHash();
            }
            // New codes never get the old ID link.
            $this->AllowLegacyId = false;

            if (Security::getCurrentUser()) {
                $this->CreatedByID = Security::getCurrentUser()->ID;
            }
        } elseif (empty($this->original['AllowLegacyId']) && $this->AllowLegacyId) {
            // The old ID link can be turned off, never on again. Compare with the stored
            // value, not isChanged(), so "1" vs 1 can never turn a working old link off.
            $this->AllowLegacyId = false;
        }

        parent::onBeforeWrite();
    }

    /**
     * Gives every existing code without a hash a hash and keeps its old ID link working.
     * Runs on every dev/build but only touches rows without a hash, so it is safe to repeat.
     */
    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();

        $table = static::getSchema()->tableName(static::class);
        $ids = DB::query(sprintf('SELECT "ID" FROM "%s" WHERE "Hash" IS NULL OR "Hash" = \'\'', $table))->column('ID');

        foreach ($ids as $id) {
            SQLUpdate::create(sprintf('"%s"', $table))
                ->addWhere(['"ID"' => $id])
                ->assign('"Hash"', static::generateUniqueHash())
                ->assign('"AllowLegacyId"', 1)
                ->execute();
        }

        if (count($ids)) {
            DB::alteration_message(sprintf('QR codes: added hash to %d existing codes, old ID links still work', count($ids)), 'changed');
        }
    }

    public static function generateUniqueHash(): string
    {
        $length = (int) static::config()->get('hash_length');
        do {
            $hash = substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
        } while (static::get()->filter('Hash', $hash)->exists());

        return $hash;
    }

    /**
     * Counts a scan without write(), so onBeforeWrite() and LastEdited are not touched.
     */
    public function registerHit(): void
    {
        $table = static::getSchema()->tableName(static::class);
        SQLUpdate::create(sprintf('"%s"', $table))
            ->addWhere(['"ID"' => $this->ID])
            ->assignSQL('"Hits"', '"Hits" + 1')
            ->execute();
    }

    /**
     * Whether the old link qr-code-handler/v1/{ID} may be used for this code.
     * A code without a hash is always a legacy code, also in the moment between
     * deploying new code and dev/build having added the hash.
     */
    public function legacyIdAllowed(): bool
    {
        return (bool) $this->AllowLegacyId || !$this->Hash;
    }

    public function getCMSValidator()
    {
        return RequiredFields::create(['Title']);
    }

    public function Link(): string
    {
        return Controller::join_links(QrCodeController::$root_url_v2, $this->Hash);
    }

    public function AbsoluteLink(): string
    {
        return Director::absoluteURL($this->Link());
    }

    public function LegacyLink(): string
    {
        return Controller::join_links(QrCodeController::$root_url, $this->ID);
    }

    public function AbsoluteLegacyLink(): string
    {
        return Director::absoluteURL($this->LegacyLink());
    }
}
