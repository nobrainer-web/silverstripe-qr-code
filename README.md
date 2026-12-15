# QR codes with redirection for Silverstripe CMS

Create QR codes in the CMS (QR codes admin) that redirect to a URL and count scans.

## Links

- **Current links:** `qr-code-handler/v2/{Hash}`. The hash is random (12 hex characters), so codes cannot be found by guessing.
- **Old links:** `qr-code-handler/v1/{ID}`. Used by codes created before version 1.1.0, which may be printed. They keep working for those codes only.

## Upgrading from 1.0 to 1.1

Run `dev/build`. It gives every existing code a hash and sets "Old link with ID works" (`AllowLegacyId`), so printed codes with the old link keep working. Codes created after the upgrade only work with the v2 link.

Until `dev/build` has run, a code without a hash is still treated as an old code, so there is no gap during deploy.

In the CMS, an old code shows both links. Turn "Old link with ID works" off only when no printed copies with the old link are in use. It cannot be turned on again.

## Behaviour

- Unknown code, inactive code and a code without URL all answer 404 with the same text. Only CMS users with access to the QR codes admin see why a known code does not redirect.
- Responses have `X-Robots-Tag: noindex`.
- Scans are counted with a direct SQL update, so a scan never writes the record.

## Configuration

```yaml
Nobrainer\QrCode\Dataobjects\QrCode:
  hash_length: 12
```
