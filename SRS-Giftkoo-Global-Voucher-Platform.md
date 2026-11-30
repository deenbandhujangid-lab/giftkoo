# Giftkoo Global Voucher Platform
## Software Requirements Specification (SRS)

**Version:** 1.2  
**Status:** Simplified corporate MVP specification  
**Date:** 30 November 2026  
**Product:** Giftkoo global voucher redemption and corporate rewards platform

---

## 1. Purpose

This SRS defines a simple first release of a global corporate voucher platform where:

1. The public Giftkoo website shows brand vouchers available by country.
2. A Giftkoo super admin onboards companies and recharges their wallets.
3. A company admin sends Giftkoo vouchers to employees, manually or in bulk.
4. An employee enters the Giftkoo voucher code and PIN on the Giftkoo website, chooses a country, brand, and available value, and redeems it for a brand voucher.
5. Giftkoo sends the issued brand voucher code and PIN to the employee by email; the employee redeems that code with the selected brand.

The first release focuses on this complete but simple flow across three front ends: **Giftkoo website/employee redemption, company admin, and super admin**. It does not include a separate direct-purchase checkout for public customers.

The supplied admin-panel screenshots are treated as UI references for the super-admin navigation: **Dashboard, Companies, Coupons, Users, Purchase Reports, and System Management**. The Companies area includes company management, recharge, vouchers, and recharge/voucher information. Coupons are sourced either from an API or entered manually.

## 2. Scope

### 2.1 In scope

- Company records with name, email, contact number, optional logo, and optional GST number.
- Company-scoped admin login and available wallet balance.
- Employee signup/login with email and mobile verification, profile updates, and voucher/redemption history.
- Super-admin company recharge by company, amount, and comment, with a Giftkoo email notification to the company.
- Email templates that Giftkoo admins can create/assign to companies and company admins can choose, create, and update.
- Company voucher sending by manual form or bulk recipient list/file, using company wallet balance.
- Giftkoo voucher issued to the company employee, protected by a code and PIN.
- Country-aware public Giftkoo brand catalogue, followed by code/PIN validation and brand voucher selection.
- Voucher recipient email with brand, amount, occasion, message, and the issued brand voucher code/PIN.
- Simple company recharge, voucher-send, and email history.
- Super-admin console and basic operational reporting.
- Country-aware brand catalogue and supplier integration boundary for Xoxoday/GyfTR, subject to API/commercial access.
- Manually managed voucher catalogue and inventory as an alternative to supplier APIs.
- Email delivery, delivery history, operational audit trail, and reconciliation.
- Role-based access control, secure handling of voucher codes/PINs, and configurable country/brand availability.

### 2.2 Out of scope for the initial release

- Native iOS/Android apps.
- Building a voucher issuer or brand redemption network.
- Automated supplier integrations until credentials, contracts, API documentation, and test environments are available.
- Foreign-exchange dealing, tax advice, or a final legal/compliance design. These require business and jurisdiction-specific review.
- Employee HR/payroll integrations unless separately approved.

## 3. Product roles and permissions

| Role | Main capabilities |
|---|---|
| Company employee/recipient | Signs up or logs in, verifies email and mobile, redeems a Giftkoo code/PIN for a selected brand voucher, and views account and redemption history. |
| Company admin | Views own company wallet and history; chooses or manages available email templates; sends vouchers manually or in bulk to employees. |
| Super admin | Creates/updates companies, assigns templates, recharges company wallets, manages Giftkoo email notifications, and maintains the brand voucher catalogue. |

Authorization must be enforced by the server for every protected operation. Company admins must only access their own company's profile, wallet, templates, and voucher sends.

## 4. Functional requirements

### 4.1 Giftkoo website and employee redemption

- **FR-CAT-01:** Show active countries; selecting a country shows only brands and available voucher denominations for that market.
- **FR-CAT-02:** Public brand cards show brand, category, local currency/available values, and relevant redemption terms.
- **FR-RED-01:** Provide a clear “Redeem Giftkoo voucher” entry point on the public website.
- **FR-RED-02:** Employee signs up or logs in and verifies both email and mobile before redemption. The employee then enters the Giftkoo voucher code and PIN. Validate both with the backend and associate redemption access with the verified account.
- **FR-RED-03:** After validation, show the voucher's remaining value and let the employee choose a country, brand, and available denomination within that balance.
- **FR-RED-04:** Confirm the selected brand voucher and value before redemption. Prevent reuse or redemption beyond the remaining Giftkoo voucher value.
- **FR-RED-05:** On successful brand-provider fulfilment, mark the redeemed value against the Giftkoo voucher, store the brand voucher securely, and email its brand code/PIN to the employee's verified email address.
- **FR-RED-06:** Show a clear success/failure status and support/contact path. A failed or uncertain provider response must not silently consume voucher value or issue a duplicate.
- **FR-RED-07:** The employee can see the result, delivery status, voucher details, and redemption history in the account.
- **FR-USER-01:** Employee can update their email and mobile number after verifying both updated contact methods.

### 4.2 Company portal

- **FR-COMP-01:** Super admin creates or updates a company with name, email, contact number, optional company logo, and optional GST number.
- **FR-COMP-02:** Each company admin signs in to a company-scoped portal and can only see that company's information.
- **FR-COMP-03:** Company admin sees the current available wallet balance, recharge history, voucher-send history, and email status.
- **FR-WAL-01:** Super admin recharges a company by selecting the company and entering amount and comment. On confirmation, the amount is added to that company's wallet.
- **FR-WAL-02:** Each recharge records company, amount, comment, date/time, and admin. It creates a Giftkoo-branded recharge email to the company's registered email and records the email status.
- **FR-WAL-03:** Company voucher sends reduce the company balance by the Giftkoo voucher value issued. A send cannot proceed when the available balance is insufficient.
- **FR-SEND-01:** Company admin can issue/send one Giftkoo voucher to an employee by entering recipient email, Giftkoo voucher value, occasion, message, and email template.
- **FR-SEND-02:** Company admin can send Giftkoo vouchers in bulk by uploading a simple recipient file with recipient email and optional name. The sender selects the Giftkoo voucher value, occasion, message, and template for that batch.
- **FR-SEND-03:** Show a preview/confirmation before a bulk send and report success or failure per recipient.
- **FR-SEND-04:** Each employee receives a Giftkoo voucher email with its unique Giftkoo code and PIN, value, and a link to redeem on Giftkoo.
- **FR-SEND-05:** Company admin can see sent Giftkoo voucher and email delivery status. Resending an email must not issue or debit for a second voucher.
- **FR-TPL-01:** Super admin can create email templates and assign which templates each company can use.
- **FR-TPL-02:** Company admin can choose an assigned template and create/update company-owned templates for future sends.
- **FR-TPL-03:** Templates support simple editable subject/body text and placeholders for recipient, company, Giftkoo voucher value, occasion, message, code, and PIN. Preview before sending.

### 4.3 Super-admin console

The initial navigation should follow the supplied screenshots:

- **Dashboard:** company count, wallet funding, voucher sends, and email failures.
- **Companies:** company profile, recharge, templates, vouchers, recharge/voucher history.
- **Coupons:** From API, Manual.
- **Email Management:** Giftkoo recharge emails and voucher email templates.
- **Purchase Reports:** company recharge and voucher-send history.
- **System Management:** country/brand catalogue and supplier settings.

Requirements:

- **FR-ADM-01:** Manage companies with name, email, contact number, optional logo, and optional GST number.
- **FR-ADM-02:** Add/update supplier-backed catalogue entries and manually entered voucher products/inventory. Manual records must identify source and inventory status.
- **FR-ADM-03:** Manage supplier connector configuration without exposing API secrets in the UI or logs.
- **FR-ADM-04:** Search/filter users, companies, orders, vouchers, batches, wallet transactions, supplier transactions, and email events.
- **FR-ADM-05:** Export permitted report data with access checks, filters, timestamp, and audit record.
- **FR-ADM-06:** Require a reason and record actor/time for privileged changes, manual wallet adjustments, refunds, and secret access.
- **FR-ADM-07:** Provide operational retry/reconciliation actions for failed supplier fulfilment or email delivery, with safeguards against duplicate voucher issuance or duplicate wallet debit.

### 4.4 Supplier integrations

- **FR-INT-01:** Use a provider adapter boundary so Xoxoday, GyfTR, and future suppliers can implement a consistent internal catalogue, availability, order, status, and fulfilment interface.
- **FR-INT-02:** Persist supplier request/response references and normalized statuses. Do not store unnecessary sensitive payloads.
- **FR-INT-03:** Handle timeouts and uncertain outcomes by checking supplier order status before retrying an issuance request.
- **FR-INT-04:** Support reconciliation between Giftkoo orders, supplier orders, voucher inventory, and ledger entries.
- **FR-INT-05:** Allow products to be disabled per country, supplier, or brand without deleting historical records.
- **FR-INT-06:** Manual voucher entry must support controlled inventory upload, uniqueness checks, inventory reservation, and audit history. Uploaded files must be validated and handled as sensitive data.

### 4.5 Notifications and email history

- **FR-EMAIL-01:** Send verification, account/security, order status, voucher delivery, company send, and operational messages using approved templates.
- **FR-EMAIL-02:** Record recipient, template/version, event type, provider message ID, timestamps, status, and failure reason in an email event log.
- **FR-EMAIL-03:** Distinguish queued, sent/accepted, delivered (when provider supports it), bounced, and failed. A successful API submission must not be presented as confirmed delivery.
- **FR-EMAIL-04:** Support safe retries and resend with idempotency/deduplication controls; retain an audit event for each attempt.

## 5. End-to-end workflows

### 5.1 Company setup, funding, and Giftkoo voucher issue

```mermaid
flowchart TD
    A[Super admin creates company: name, email, phone, optional logo/GST] --> B[Assign email template]
    B --> C[Super admin recharges: company, amount, comment]
    C --> D[Add amount to company wallet]
    D --> E[Send Giftkoo recharge email to company]
    E --> F[Company admin signs in and sees balance]
    F --> G{Send type}
    G -- Manual --> H[Enter employee email]
    G -- Bulk --> I[Upload employee recipient list]
    H --> J[Choose Giftkoo voucher value, occasion, message, template]
    I --> J
    J --> K[Preview and confirm]
    K --> L[Check wallet and create Giftkoo voucher]
    L --> M[Email Giftkoo code and PIN to employee]
    M --> N[Employee opens Giftkoo redeem page]
    N --> O[Enter Giftkoo code and PIN]
    O --> P[Choose country, brand, and value]
    P --> Q[Issue brand voucher and email brand code/PIN]
    Q --> R[Employee redeems with the brand]
```

### 5.2 Employee Giftkoo voucher redemption

```mermaid
flowchart TD
    A[Open Giftkoo website] --> B[Choose country and browse brands]
    B --> C[Select Redeem Giftkoo voucher]
    C --> D[Enter Giftkoo code and PIN]
    D --> E{Voucher valid and has balance?}
    E -- No --> F[Show safe error and support link]
    E -- Yes --> G[Show available balance]
    G --> H[Choose country, brand, and denomination]
    H --> I[Confirm redemption]
    I --> J[Request brand voucher from supplier]
    J --> K{Fulfilled?}
    K -- Yes --> L[Deduct redeemed value from Giftkoo voucher]
    L --> M[Email brand voucher code and PIN]
    K -- No or unknown --> N[Keep value safe and reconcile before retry]
```

### 5.3 Supplier/API and manual catalogue operations

```mermaid
flowchart LR
    A[Supplier API or manual inventory] --> B[Normalize product and denomination]
    B --> C[Admin review and country/brand activation]
    C --> D[Giftkoo voucher redemption]
    D --> E[Validate Giftkoo voucher balance]
    E --> F[Issue brand voucher with idempotency reference]
    F --> G{Confirmed result?}
    G -- Yes --> H[Persist voucher and settle ledger]
    G -- Unknown --> I[Query supplier and reconcile before retry]
    G -- Failed --> J[Release reservation / refund per policy]
```

## 6. Core business rules

1. A recharge is added to the selected company's wallet only after the super admin confirms it.
2. A company send cannot exceed its available wallet balance.
3. A company send debits the wallet when a Giftkoo voucher is created. Resending its email does not create another voucher or debit again.
4. Company users only see their own company information and assigned templates.
5. Giftkoo voucher codes/PINs and brand voucher codes/PINs are separate secrets; protect each and never expose them in logs.
6. Recharge and voucher emails have visible delivery status; sending an email is not represented as confirmed delivery unless the email provider confirms it.
7. If a supplier result is uncertain, check the existing supplier request before trying again, to avoid duplicate vouchers or debits.

## 7. Data entities (logical)

- **User:** company admin identity, login credentials, status, timestamps.
- **Company:** name, email, contact number, optional logo, optional GST number, and status.
- **CompanyWallet:** company, current balance, recharge/send transactions.
- **Country / Currency / Brand / VoucherProduct / Denomination:** localized catalogue and availability.
- **Supplier / SupplierProduct / SupplierOrder:** provider metadata, references, normalized status.
- **GiftkooVoucher:** unique encrypted Giftkoo code/PIN, face value, remaining value, recipient, company, status, expiry, and redemption history.
- **BrandVoucher:** encrypted brand-issued code/PIN, country, brand, denomination, supplier reference, recipient, expiry, and fulfilment status.
- **CompanyLedgerEntry:** immutable funding, reservation, debit, release, refund, or adjustment.
- **SendBatch / SendRecipient:** upload reference, validation results, row status, recipient outcome.
- **EmailTemplate:** Giftkoo or company-owned template, subject/body, company assignment.
- **EmailEvent:** recharge/voucher message recipient, timestamp, provider status, and failure reason.
- **AuditEvent:** actor, action, entity, timestamp, reason, and safe before/after metadata.

## 8. Non-functional requirements

- **Security:** HTTPS everywhere; secure password hashing; MFA for super admins (recommended mandatory); least privilege; CSRF/XSS/SQL injection protections; rate limits for authentication and verification; secrets managed outside source control; encrypted voucher secrets; log redaction.
- **Privacy:** Collect only required personal data; define retention, deletion, consent, and data-subject workflows for applicable jurisdictions.
- **Reliability:** Queue supplier calls and bulk sends; retry transient failures with bounded backoff; use idempotency, transactional ledger updates, and reconciliation jobs.
- **Performance:** Target catalogue/search response under 2 seconds at the 95th percentile under agreed launch load; process bulk sends asynchronously and show progress. Final capacity targets require expected traffic and batch sizes.
- **Availability/Recovery:** Agree production SLO, backup frequency, RPO/RTO, and disaster-recovery procedure before launch.
- **Usability:** Responsive web UI, accessible forms and status messages, clear currency/time-zone display, and localized country/brand content where required.
- **Auditability:** Record privileged actions and financial/voucher state transitions; logs must be searchable and protected from unauthorized alteration.
- **Maintainability:** Separate web UI, backend domain/API, supplier adapters, email/payment adapters, and background processing.
- **Observability:** Centralized structured logs, metrics, queue health, supplier latency/error alerts, email failures, and wallet/order reconciliation alerts.

## 9. Recommended technology (initial proposal)

This is a proposal for approval, not a final implementation decision. React and Python serve different layers and work together:

- **Frontend:** React + TypeScript, responsive design, React Router, and a consistent component/design system. React renders the customer, company, and super-admin interfaces.
- **Backend:** Python + Django REST Framework for authentication, permissions, catalogue, orders, ledger, admin/company APIs, and integrations. Django is recommended over a minimal API framework here because the product needs substantial role-based administration, data management, and operational workflows.
- **Database:** PostgreSQL, using database transactions and constraints for orders, wallet ledger, and voucher allocation.
- **Queues/cache:** Redis + Celery for supplier fulfilment, email, imports, and reconciliation.
- **Files:** Private object storage for bulk-upload files and reports, with short-lived authorized access and retention rules.
- **Email:** Transactional email provider with delivery/bounce webhooks and template/version tracking.
- **Payments:** No online customer checkout is required for the corporate MVP. Select a payment provider later if/when the individual customer marketplace is started.
- **Integrations:** Dedicated Xoxoday and GyfTR adapters after API access, commercial terms, supported countries, and voucher delivery semantics are confirmed.
- **Deployment:** Environments for development, staging/UAT, and production; CI checks, migrations, backups, secret management, and monitoring.

The web frontend must not call supplier APIs directly or contain supplier/payment credentials. All financial and voucher issuance decisions are enforced by the Python backend. React is not replaced by Python: React handles the browser UI, while Django provides the server-side API and business rules.

## 10. Acceptance criteria for first release

1. Super admin can create a company with name, email, contact number, and optional logo/GST.
2. Super admin can recharge a selected company's wallet with an amount and comment; the wallet balance and recharge history update.
3. The recharge creates a Giftkoo email event addressed to that company's registered email.
4. Super admin can create a template and assign it to one or more companies.
5. Company admin can see only their own wallet, assigned templates, and voucher history.
6. Company admin can prepare manual and bulk Giftkoo voucher sends with recipient email, Giftkoo voucher value, occasion, message, and template.
7. The system shows a send preview and rejects a send when wallet balance is insufficient.
8. Each company send creates a Giftkoo voucher with its own code/PIN; an employee with a verified Giftkoo account can exchange it for a brand voucher through the redeem page.
9. Email resend does not issue another Giftkoo voucher or debit the company wallet again.
10. Recharge and voucher email status is visible to the appropriate company/super admin users.
11. Employee must verify email and mobile before redeeming; profile and redeemed voucher history are available after login.

## 11. Suggested delivery phases

1. **Foundation:** React admin/company portal screens and Django API/database setup.
2. **Company setup:** company profile, company-admin login, company scoping.
3. **Wallet and emails:** admin recharge, wallet history, Giftkoo recharge email, and email status.
4. **Templates and sends:** company-assigned templates, manual/bulk sending, supplier voucher fulfilment, code/PIN email.
5. **Launch checks:** supplier/email testing, permission checks, backup, monitoring, and company UAT.

## 12. Decisions required before implementation

These are deliberately recorded as open decisions rather than assumed requirements:

1. Which countries/currencies and voucher brands are available for the first company launch?
2. Which Xoxoday/GyfTR API and commercial account will supply vouchers and return code/PIN?
3. Should bulk sending use CSV upload, Excel upload, or both?
4. Which transactional email provider and Giftkoo sender address should be used?
5. What recharge confirmation/approval is required before an admin adds wallet balance?
6. What logo file formats and maximum file size should be accepted?
7. What company login invitation and password setup flow should be used?

## 13. Glossary

- **Giftkoo voucher:** A Giftkoo-issued stored-value voucher given by a company to an employee, represented by a unique Giftkoo code and PIN. The recipient redeems it on the Giftkoo website for a selected brand voucher.
- **Brand voucher:** The selected brand's own voucher, represented by a brand-issued code and, where required, a PIN. The recipient redeems it with that brand.
- **Denomination:** A fixed voucher value or permitted value option in a particular currency.
- **Supplier/provider:** Xoxoday, GyfTR, or another contracted voucher source.
- **Company balance:** Ledger-derived funds available for a company's voucher sends.
- **Reservation:** Temporary hold against available customer payment/company balance while fulfilment is in progress.
- **Fulfilment:** Confirmed issuance or allocation of a valid voucher to an order/recipient.
- **Idempotency:** A repeat request with the same operation key does not create another order, voucher, or debit.
- **Email event history:** Auditable record of email submission and available delivery/bounce outcomes.
