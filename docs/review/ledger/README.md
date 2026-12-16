# Accounts ledger · local demo

| Screen | Before | After |
|---|---|---|
| accounts 1366 dark | ![Before](before/accounts-1366-dark.png) | ![After](after/accounts-1366-dark.png) |
| accounts 1366 light | ![Before](before/accounts-1366-light.png) | ![After](after/accounts-1366-light.png) |
| accounts 390 dark | ![Before](before/accounts-390-dark.png) | ![After](after/accounts-390-dark.png) |
| accounts 390 light | ![Before](before/accounts-390-light.png) | ![After](after/accounts-390-light.png) |
| statement 1366 dark | ![Before](before/statement-1366-dark.png) | ![After](after/statement-1366-dark.png) |
| statement 1366 light | ![Before](before/statement-1366-light.png) | ![After](after/statement-1366-light.png) |
| statement 390 dark | ![Before](before/statement-390-dark.png) | ![After](after/statement-390-dark.png) |
| statement 390 light | ![Before](before/statement-390-light.png) | ![After](after/statement-390-light.png) |

## Checks

- A demo run at 1366 and 390 px exercised account search, opening a statement, the payment drawer, switching to a claim, the category editor, the transaction filter and an account-specific return. Neither screen nor its table needed horizontal scrolling. At 390 px the directory heading started at 83 px and the statement heading at 103 px.
- Saved and restored multiple categories and status, then posted a discount claim on an isolated SQLite demo. The claim appeared in the statement.
- The feature suite creates 1,001 synthetic direct accounts, exercises 25, 50 and 100 rows per page, and checks scoped access and reconciliation against the existing ledger.
- The comparison uses the November 2026 working month. The directory shows original account openings and current balances. A statement shows its selected period's opening and closing figures. Its Today line appears when the current balance differs.
- Account categories are optional, comma-separated labels. Status is informational. Roles and account keys still control actions. The metadata migration is required before using these pages.
- Both bank and cash payments use the existing payment form. Claims, returns and credit notes keep their existing rules. General adjustments are out of scope by owner decision.
