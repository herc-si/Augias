---
title: Two-factor authentication
description: Protect your Augias account with a second verification step at login.
sidebar_position: 2
---

# Two-factor authentication

Two-factor authentication (2FA) adds a second verification step after your password. Even if someone learns your password, they still need your phone or email to sign in.

:::info On the hosted service
An authenticator app is optional there, but recommended: your IBAN is on your invoices. The setup offers it; if you choose `Later`, it stays in the `A few things to set up` list on the dashboard. A trusted device only asks for the code every 30 days. The email code isn't offered there, since a hacked mailbox would give away both the password reset link and the code.
:::

## Open 2FA settings

Click your avatar at the top right, choose `Profile`, then `Two-Factor Authentication` in the page's navigation. You can also navigate directly to `/profile/2fa`.

## Choose an authentication method

Augias supports two independent 2FA methods. You can enable one or both.

### Email authentication

When enabled, Augias emails you a 6-digit code each time you log in. Codes are sent to your account's email address.

Click `Enable` under **Email Authentication** to turn it on. The status badge next to the method changes to `Enabled`.

### Authenticator app (TOTP)

When enabled, you generate 6-digit codes in an app like Google Authenticator, Authy, or any TOTP-compatible app — no internet needed once set up.

1. Click `Enable` under **Authenticator App**. A **Set Up Authenticator App** dialog opens.
2. Open your authenticator app and scan the QR code shown. If you can't scan it, click `Can't scan? Enter manually` to reveal the secret key — type it into your app instead.
3. Your app generates a 6-digit code. Enter it in the `Enter the 6-digit code from your app` field.
4. Click `Verify & Enable`.

## Backup codes

When you enable any 2FA method, Augias generates a set of single-use backup codes. Use one if you lose access to your phone or email.

The **Backup Codes** section shows how many codes remain. From there you can:

- **View Codes** — display all remaining codes.
- **Download** — save them as a text file (`augias-backup-codes-YYYY-MM-DD.txt`). Store this somewhere safe.
- **Regenerate Codes** — invalidates all existing codes and creates a fresh set.

:::warning
Each backup code can only be used once. Regenerating codes permanently invalidates any you haven't used yet.
:::

## Signing in with 2FA

After entering your password on the login page, you are redirected to a verification screen. Enter the 6-digit code from your email or authenticator app.

Check `Don't ask for the code on this device for 30 days` if you're on a personal computer you use regularly: you'll still be asked for your password, but not for the code, for 30 days.

The `Stay signed in for 7 days (no password or code)` box on the login page goes further: for 7 days, you come back to Augias without typing anything. Only check it on a device that's yours alone.

### Using a backup code

If you no longer have your phone, enter one of your backup codes (they look like `A1B2C3-D4E5F6`) on the verification screen instead of the 6-digit code. Then set up your authenticator app again on your new phone.

### No phone and no backup codes

If several of you work in a company, ask the owner or an administrator: they can [reset your two-factor authentication](../companies/team-and-roles.md#resetting-a-members-two-factor-authentication) from the team page, provided your account belongs to that company alone.

Otherwise, on the hosted service, write to [contact@herc-si.fr](mailto:contact@herc-si.fr) **from your account's email address**. Give:

- your company's SIRET (or SIREN);
- the name of one of your clients, as you entered it in Augias;
- if you have issued an invoice already, the number and total including tax of the last one.

If a mobile phone is on your [profile](./user-profile.md), we may also text you to confirm the request.

Once checked, your two-factor authentication is reset and you are told by email. You then sign in with your password, and set up an authenticator app again from your profile.

:::warning
A request sent from any address other than the account's is refused, even if you say it is your new address: that is what stops someone else from passing themselves off as you.
:::

## Trusted devices

If you ticked `Don't ask for the code on this device for 30 days` during login, the **Trusted Device** section appears in your 2FA settings. Click `Revoke Trust` to require 2FA on this device again immediately.

## Disabling 2FA

Click `Disable` next to the method you want to turn off. If you disable all methods, your backup codes are also cleared.

## Related

- [Updating your profile](./user-profile.md)
- [Google OAuth login](../integrations/google-oauth.md)
