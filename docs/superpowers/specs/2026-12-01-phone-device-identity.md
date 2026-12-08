# Phone and Device Identity Rules

## Intent

Use each normalized phone number as the permanent, unique business identity for one staff account. Let that account replace its browser/device registration repeatedly without creating another account or allowing two active devices at once.

## Rules

1. Normalize Vietnam mobile numbers before lookup, assignment, comparison, and storage. The database unique constraint on `users.phone` is authoritative.
2. A phone may be assigned once to an account. An unset phone may be linked by owner-approved enrollment; an already-set phone cannot be edited through the application.
3. A passkey is the credential for the account; passkeys belong to the user row identified by that unique phone. A browser/device registration is a separate approval record.
4. Each account may have at most one `ACTIVE` approved device and one unresolved device/enrollment request. Revoked device history and old passkeys are not silently deleted.
5. Owner approval captures the active-device ID (or null). If the active device changed before approval or completion, reject with a visible conflict and require a fresh review.
6. Approval of an enrollment does not revoke the current device. The new browser must prove possession by completing a passkey registration. In the same database transaction, activate the new device, revoke the prior device, invalidate the prior sessions, reject competing requests, and record audit events. A failed/abandoned ceremony leaves the previous active device intact.
7. Manual device approval is permitted only after the new browser has authenticated with an existing passkey. It checks the expected active-device ID and atomically replaces the active device.
8. Replacing a device can be repeated. Device rows and passkey records remain as history; only the active pointer changes.
9. The owner account follows the same one-active-device rule. There is no `owner_parallel` exception.
10. A revoked or inactive account/device cannot access business endpoints. Account suspension revokes all devices and pending requests. Phone assignment, device approval/revocation, and account suspension are audited without recording the phone value or credentials in audit metadata.
11. Enrollment status is bound to the browser that created it. The requesting browser checks status automatically and completes registration there; approval alone cannot silently create a passkey on another browser.

## Existing implementation and chosen approach

Keep Laravel, the current passkey/WebAuthn flow, `users.phone` uniqueness, `approved_devices`, and the database active-device constraint. Align the frontend with production's existing `expected_device_id` safety check, bring that check into versioned backend source, prevent changing an assigned phone, serialize duplicate requests by phone/account, and migrate existing duplicate active records by preserving the most recently used device per account. On the live Owner account, retain the device with latest `last_seen_at` and preserve all other device rows as revoked history.

## Risks and safeguards

- Phone-number recycling or a mistaken first assignment requires an owner-managed identity-recovery policy outside ordinary account editing; regular UI edits cannot silently change identity.
- The live Owner account has multiple active device records. Migration must take a protected database backup, preserve the most recently used device, revoke other active records with audit history, remove the schema exception, and confirm the retained device remains active.
- A replacement enrollment is not complete until the new browser successfully creates its passkey. The old device remains active until then.
- Safari and Chrome, including an installed web app, may hold distinct browser storage/passkey contexts; each registration is a browser/device record even when used on one physical iPhone.
