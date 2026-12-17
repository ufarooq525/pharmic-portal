# Phase 6 - Offline work

## Using the pilot

1. Use HTTPS or a loopback address on a private device. Sign in online and choose **Offline work** from Invoices or Accounts ledger.
2. Name the browser, choose a separate passphrase of at least 12 characters and request approval. The owner checks the staff name, device and request number in **Offline devices** before approving. Keep the passphrase safe. It cannot be recovered.
3. Unlock online and wait for the last sync time. Bookmark the **Offline work** page on this browser. This page works for 24 hours from its last successful catalog refresh. The portal itself still needs a connection.
4. Save a draft invoice or provisional payment. Save before leaving the page. Nothing posts automatically. There is no official receipt or stock change until successful online confirmation.
5. When online, review each entry against the current server figures. Check warnings, especially stock and possible duplicate payments. After a connection interruption, use **Check posting status** on the same draft. Do not re-enter it as a new transaction.
6. Lock the workspace before stepping away. Signing out requires a new online sign-in. Browser storage is local. Clearing site data, losing the passphrase or a browser removing its storage can permanently lose unsent work. Finish posting before replacing a device.

## Scope and recovery

The service worker caches four public workspace files. The account and product choices and drafts live in an encrypted IndexedDB record per user on that browser. Approved staff can work offline until the local window ends. Disconnected browsers cannot receive a revocation until reconnect. Keep the device clock accurate. Revoke access from **Offline devices** to stop server requests and keep the original browser available if a draft needs recovery. Only the owner can approve a device again.

Before rollout, back up the database and verify restoration. The migration adds two tables. For a rollback, stop new offline posting and retain the device and submission tables and browser storage. Dropping the submission log would remove duplicate protection. The existing invoice and payment records are authoritative. Compare the log references with posted entries before resuming. No production rollout is part of this change.

## Verification

Run the PHP suite and build assets. With Playwright available, run `node tools/check-offline.mjs` from the project root. Set `CHROME=1` to use installed Chrome. This creates a disposable seeded SQLite database and loopback server. It exercises offline reload, incorrect passphrase, cache contents, interrupted payment posting, acknowledgment and sign-out.

The seeded screenshots below compare the invoice and ledger entry points. Select any image for a larger view.

## Invoices

| Screen | Before | After |
|---|---|---|
| 1366 px light | ![Invoices before at 1366 px light](before-invoices-light.png) | ![Invoices after at 1366 px light](after-invoices-light.png) |
| 1366 px dark | ![Invoices before at 1366 px dark](before-invoices-dark.png) | ![Invoices after at 1366 px dark](after-invoices-dark.png) |
| 390 px light | ![Invoices before at 390 px light](before-invoices-phone.png) | ![Invoices after at 390 px light](after-invoices-phone.png) |
| 390 px dark | ![Invoices before at 390 px dark](before-invoices-night.png) | ![Invoices after at 390 px dark](after-invoices-night.png) |

## Accounts ledger

| Screen | Before | After |
|---|---|---|
| 1366 px light | ![Accounts ledger before at 1366 px light](before-ledger-light.png) | ![Accounts ledger after at 1366 px light](after-ledger-light.png) |
| 1366 px dark | ![Accounts ledger before at 1366 px dark](before-ledger-dark.png) | ![Accounts ledger after at 1366 px dark](after-ledger-dark.png) |
| 390 px light | ![Accounts ledger before at 390 px light](before-ledger-phone.png) | ![Accounts ledger after at 390 px light](after-ledger-phone.png) |
| 390 px dark | ![Accounts ledger before at 390 px dark](before-ledger-night.png) | ![Accounts ledger after at 390 px dark](after-ledger-night.png) |

## Set up this browser

| Screen | Details |
|---|---|
| 1366 px light | ![Set up this browser after at 1366 px light](after-setup-light.png) |
| 1366 px dark | ![Set up this browser after at 1366 px dark](after-setup-dark.png) |
| 390 px light | ![Set up this browser after at 390 px light](after-setup-phone.png) |
| 390 px dark | ![Set up this browser after at 390 px dark](after-setup-night.png) |

## Owner device controls

| Screen | Details |
|---|---|
| 1366 px light | ![Owner device controls after at 1366 px light](after-devices-light.png) |
| 1366 px dark | ![Owner device controls after at 1366 px dark](after-devices-dark.png) |
| 390 px light | ![Owner device controls after at 390 px light](after-devices-phone.png) |
| 390 px dark | ![Owner device controls after at 390 px dark](after-devices-night.png) |

## Offline workspace

| Screen | Details |
|---|---|
| 1366 px light | ![Offline workspace after at 1366 px light](after-home-light.png) |
| 1366 px dark | ![Offline workspace after at 1366 px dark](after-home-dark.png) |
| 390 px light | ![Offline workspace after at 390 px light](after-home-phone.png) |
| 390 px dark | ![Offline workspace after at 390 px dark](after-home-night.png) |

## Invoice draft

| Screen | Details |
|---|---|
| 1366 px light | ![Invoice draft after at 1366 px light](after-invoice-light.png) |
| 1366 px dark | ![Invoice draft after at 1366 px dark](after-invoice-dark.png) |
| 390 px light | ![Invoice draft after at 390 px light](after-invoice-phone.png) |
| 390 px dark | ![Invoice draft after at 390 px dark](after-invoice-night.png) |

## Provisional payment

| Screen | Details |
|---|---|
| 1366 px light | ![Provisional payment after at 1366 px light](after-payment-light.png) |
| 1366 px dark | ![Provisional payment after at 1366 px dark](after-payment-dark.png) |
| 390 px light | ![Provisional payment after at 390 px light](after-payment-phone.png) |
| 390 px dark | ![Provisional payment after at 390 px dark](after-payment-night.png) |

## Pending drafts during a disconnection

| Screen | Details |
|---|---|
| 1366 px light | ![Pending drafts during a disconnection after at 1366 px light](after-pending-light.png) |
| 1366 px dark | ![Pending drafts during a disconnection after at 1366 px dark](after-pending-dark.png) |
| 390 px light | ![Pending drafts during a disconnection after at 390 px light](after-pending-phone.png) |
| 390 px dark | ![Pending drafts during a disconnection after at 390 px dark](after-pending-night.png) |

## Server review before posting

| Screen | Details |
|---|---|
| 1366 px light | ![Server review before posting after at 1366 px light](after-review-light.png) |
| 1366 px dark | ![Server review before posting after at 1366 px dark](after-review-dark.png) |
| 390 px light | ![Server review before posting after at 390 px light](after-review-phone.png) |
| 390 px dark | ![Server review before posting after at 390 px dark](after-review-night.png) |
